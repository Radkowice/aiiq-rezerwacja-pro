<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../helpers/supabase.php';
require_once __DIR__ . '/../helpers/plan_features.php';
require_once __DIR__ . '/../helpers/branding-assets.php';
require_once __DIR__ . '/../helpers/public_response.php';
require_once __DIR__ . '/../system/tenant.php';

start_secure_session();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Metoda niedozwolona.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}


header('Content-Type: application/json; charset=utf-8');
// Dane sesji i konta nie mogą być buforowane w przeglądarce ani pośrednikach.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

// Odrzucamy brak sesji i niepoprawny format tożsamości przed jakimkolwiek odczytem danych.
$sessionUser = $_SESSION['user'] ?? null;
if (!is_array($sessionUser) || empty($sessionUser['id']) || empty($sessionUser['tenant_id'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Niezalogowany'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (string) ($sessionUser['id'] ?? '');
$tenantId = (string) ($sessionUser['tenant_id'] ?? '');

// Rola z sesji jest wyłącznie wstępnym filtrem; ostatecznie sprawdzamy ją w bazie.
$sessionRole = $sessionUser['role'] ?? null;
if (!is_string($sessionRole) || !in_array(strtolower(trim($sessionRole)), ['admin', 'administrator'], true)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'Brak uprawnień administratora'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$supabaseUrl = rtrim((string) getenv('SUPABASE_URL'), '/');
$supabaseKey = (string) (getenv('SUPABASE_SERVICE_ROLE_KEY') ?: getenv('SUPABASE_KEY') ?: '');
$schema = (string) (getenv('SUPABASE_DB_SCHEMA') ?: 'rezerwacja_pro');

if ($userId === '' || $tenantId === '') {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Nieprawidłowa sesja'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($supabaseUrl === '' || $supabaseKey === '') {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Brak konfiguracji Supabase'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!session_tenant_matches_current_host($supabaseUrl, $supabaseKey, $schema)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Sesja nie pasuje do domeny'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$headers = supabaseHeaders($supabaseKey, $schema);

$userUrl = $supabaseUrl
    . '/rest/v1/users?select=email,role,is_active'
    . '&id=eq.' . rawurlencode($userId)
    . '&tenant_id=eq.' . rawurlencode($tenantId)
    . '&limit=1';

$ch = curl_init($userUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_TIMEOUT => 15,
]);

$userResponse = curl_exec($ch);
$userHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$userCurlError = curl_error($ch);
curl_close($ch);

// Błąd transportu lub PostgREST nie jest dowodem dezaktywacji konta: odmowa bez niszczenia sesji.
if ($userResponse === false || $userCurlError !== '' || (int) $userHttpCode !== 200) {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'error' => 'Usługa chwilowo niedostępna.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Zachowujemy typy JSON: rekord użytkownika musi być obiektem, a nie zagnieżdżoną listą.
// json_decode bez trybu asocjacyjnego odróżnia {} od [], co chroni sesję przy wadliwej odpowiedzi.
$userData = json_decode((string) $userResponse);
if (!is_array($userData)) {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'error' => 'Usługa chwilowo niedostępna.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Brak użytkownika w zweryfikowanej odpowiedzi unieważnia historyczną sesję.
if (count($userData) === 0) {
    clear_secure_session();
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Niezalogowany'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Odrzucamy nieprawidłową liczność i elementy listowe; błąd upstream nie unieważnia sesji.
if (count($userData) !== 1 || !($userData[0] instanceof stdClass)) {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'error' => 'Usługa chwilowo niedostępna.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Dopiero po sprawdzeniu typu obiektu konwertujemy pola rekordu do tablicy asocjacyjnej.
$user = (array) $userData[0];

// Brak boolean true oznacza konto nieaktywne; sesja nie może zachować dostępu do planu i brandingu.
if (($user['is_active'] ?? null) !== true) {
    clear_secure_session();
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Niezalogowany'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Sesja nie zastępuje uprawnienia w bazie; rolę weryfikujemy ponownie przed odczytem planu.
$dbRole = $user['role'] ?? null;
if (!is_string($dbRole) || !in_array(strtolower(trim($dbRole)), ['admin', 'administrator'], true)) {
    clear_secure_session();
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'Brak uprawnień administratora'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Plan i jego cache odczytujemy dopiero po potwierdzeniu aktywnego administratora właściwego tenanta.
$planContext = plan_features_get_context('');
try {
    $resolvedPlanContext = plan_features_get_context($tenantId);
    if (is_array($resolvedPlanContext)) {
        $planContext = $resolvedPlanContext;
    }
} catch (Throwable $e) {
    // Zachowujemy dotychczasowy fallback do planu domyślnego; ryzyko F3 wymaga osobnego audytu i naprawy.
    $planContext = plan_features_get_context('');
}

$brandingUrl = $supabaseUrl
    . '/rest/v1/tenant_branding?select=client_name,client_number,admin_theme,service_title_front,logo_url_front,favicon_url_front,reservations_style,calendar_front_style,calendar_form_fields'
    . '&tenant_id=eq.' . rawurlencode($tenantId)
    . '&limit=1';

$ch = curl_init($brandingUrl);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_TIMEOUT => 15,
]);

$brandingResponse = curl_exec($ch);
$brandingHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$brandingCurlError = curl_error($ch);
curl_close($ch);

if ($brandingCurlError) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Błąd połączenia z Supabase przy pobieraniu brandingu',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($brandingHttpCode !== 200) {
    http_response_code($brandingHttpCode ?: 500);
    echo json_encode([
        'success' => false,
        'error' => 'Błąd Supabase przy pobieraniu brandingu',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$brandingData = json_decode((string) $brandingResponse, true);
$branding = is_array($brandingData) && is_array($brandingData[0] ?? null)
    ? $brandingData[0]
    : null;

if (is_array($branding)) {
    $branding['logo_url_front'] = branding_asset_public_url((string)($branding['logo_url_front'] ?? ''), $tenantId, 'logo');
    $branding['favicon_url_front'] = branding_asset_public_url((string)($branding['favicon_url_front'] ?? ''), $tenantId, 'favicon');
}

$payload = [
    'success' => true,
    // Zwracamy wyłącznie dotychczasowe pola publicznego kontraktu użytkownika.
    'user' => [
        'email' => (string) ($user['email'] ?? ''),
        'role' => (string) ($user['role'] ?? ''),
    ],
    'branding' => $branding,
    'public_identity' => public_response_identity(is_array($branding) ? $branding : null),
    'plan_context' => $planContext
];

echo json_encode(public_response_sanitize($payload), JSON_UNESCAPED_UNICODE);
