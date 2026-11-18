<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../helpers/supabase.php';
require_once __DIR__ . '/../helpers/plan_features.php';
require_once __DIR__ . '/../helpers/branding-assets.php';
require_once __DIR__ . '/../helpers/public_response.php';
require_once __DIR__ . '/../system/tenant.php';

start_secure_session();

// Zwraca jedynie oczyszczony JSON i kończy wykonanie endpointu.
function admin_bootstrap_json(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode(public_response_sanitize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Pobiera wyłącznie listę rekordów JSON z PostgREST; brak prawidłowej odpowiedzi oznacza błąd.
function admin_bootstrap_request(string $url, string $supabaseKey, string $schema): array
{
    $ch = curl_init($url);

    // Nie wykonujemy dalszych operacji, gdy nie udało się utworzyć uchwytu cURL.
    if ($ch === false) {
        return [
            'ok' => false,
            'httpCode' => 0,
            'curlErrno' => 0,
            'invalidPayload' => false,
            'data' => null,
        ];
    }

    // Nie kontynuujemy żądania, jeżeli nie udało się ustawić wymaganych zabezpieczeń cURL.
    $optionsSet = curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => supabaseHeaders($supabaseKey, $schema),
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
    ]);

    if ($optionsSet !== true) {
        curl_close($ch);
        return [
            'ok' => false,
            'httpCode' => 0,
            'curlErrno' => 0,
            'invalidPayload' => false,
            'data' => null,
        ];
    }

    $response = curl_exec($ch);
    $curlErrno = curl_errno($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // PostgREST dla zapytań SELECT powinien zwracać tablicę rekordów, w tym pustą [].
    $decoded = $response === false ? null : json_decode((string) $response, true);
    $validPayload = $response !== false
        && str_starts_with(ltrim((string) $response), '[')
        && is_array($decoded)
        && array_is_list($decoded);

    return [
        'ok' => $response !== false && $curlErrno === 0 && $httpCode === 200 && $validPayload,
        'httpCode' => $httpCode,
        'curlErrno' => $curlErrno,
        'invalidPayload' => $response !== false && $httpCode === 200 && !$validPayload,
        'data' => $validPayload ? $decoded : null,
    ];
}

// Rejestruje wyłącznie techniczne metadane błędu, bez kluczy API i danych tenantów.
function admin_bootstrap_log_backend_error(string $operation, array $result): void
{
    error_log(sprintf(
        '[admin_bootstrap] backend_error operation=%s http_code=%d curl_errno=%d invalid_payload=%d',
        $operation,
        (int) ($result['httpCode'] ?? 0),
        (int) ($result['curlErrno'] ?? 0),
        !empty($result['invalidPayload']) ? 1 : 0
    ));
}

// Rozpoznaje uprawnienia administratora zarówno w sesji, jak i w wierszu bazy.
function admin_bootstrap_is_admin_role($role): bool
{
    if (!is_string($role)) {
        return false;
    }

    $normalized = strtolower(trim($role));

    return in_array($normalized, ['admin', 'administrator'], true);
}

// Wybiera pierwszy rekord z wcześniej zweryfikowanej listy rekordów API.
function admin_bootstrap_first_row(array $result): ?array
{
    $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
    $row = $rows[0] ?? null;

    return is_array($row) ? $row : null;
}

// Buduje widoczność sekcji panelu na podstawie efektywnych uprawnień planu.
function admin_bootstrap_sections(array $planContext): array
{
    $features = is_array($planContext['features'] ?? null) ? $planContext['features'] : [];

    return [
        'rezerwacje' => true,
        'blokady' => true,
        'personel' => !empty($features['staff_module']),
        'usluga-platnosci' => !empty($features['online_payments']),
        'email' => true,
        'integracje' => true,
        'dokumenty_prawne' => !empty($features['legal_documents']),
        'informacje' => true,
        'ustawienia' => true,
        'moje_konto' => true,
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Metoda niedozwolona.'
    ], 405);
}

$sessionUser = $_SESSION['user'] ?? null;

if (!is_array($sessionUser) || empty($sessionUser['id']) || empty($sessionUser['tenant_id'])) {
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Niezalogowany'
    ], 401);
}

if (!admin_bootstrap_is_admin_role($sessionUser['role'] ?? '')) {
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Brak uprawnień administratora'
    ], 403);
}

$userId = (string) ($sessionUser['id'] ?? '');
$tenantId = (string) ($sessionUser['tenant_id'] ?? '');
$supabaseUrl = rtrim((string) getenv('SUPABASE_URL'), '/');
$supabaseKey = (string) (getenv('SUPABASE_SERVICE_ROLE_KEY') ?: getenv('SUPABASE_KEY') ?: '');
$schema = (string) (getenv('SUPABASE_DB_SCHEMA') ?: 'rezerwacja_pro');

if ($userId === '' || $tenantId === '') {
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Nieprawidłowa sesja'
    ], 401);
}

if ($supabaseUrl === '' || $supabaseKey === '') {
    error_log('[admin_bootstrap] missing_backend_configuration');
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Usługa chwilowo niedostępna.'
    ], 503);
}

if (!session_tenant_matches_current_host($supabaseUrl, $supabaseKey, $schema)) {
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Sesja nie pasuje do domeny'
    ], 401);
}

$userResult = admin_bootstrap_request(
    $supabaseUrl
        . '/rest/v1/users?select=email,role,is_active'
        . '&id=eq.' . rawurlencode($userId)
        . '&tenant_id=eq.' . rawurlencode($tenantId)
        . '&limit=1',
    $supabaseKey,
    $schema
);

if (!$userResult['ok']) {
    // Nie przekazujemy do przeglądarki szczegółów błędu upstream ani jego statusu HTTP.
    admin_bootstrap_log_backend_error('users', $userResult);
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Usługa chwilowo niedostępna.'
    ], 502);
}

$user = admin_bootstrap_first_row($userResult);

if (!$user) {
    // Konto usunięte w bazie nie może zachować dostępu dzięki starej sesji.
    clear_secure_session();
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Niezalogowany'
    ], 401);
}

// Każde użycie istniejącej sesji wymaga ponownego potwierdzenia aktywności konta w bazie.
// Brak pola, NULL, 0 i false oznaczają odmowę; wymagamy rzeczywistej wartości JSON true.
if (($user['is_active'] ?? null) !== true) {
    clear_secure_session();
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Niezalogowany'
    ], 401);
}

// A-01: rola w bazie jest autorytatywna; sesja sama nie nadaje uprawnień.
if (!admin_bootstrap_is_admin_role($user['role'] ?? '')) {
    error_log('[admin_bootstrap] database_role_not_admin');
    clear_secure_session();
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Brak uprawnień administratora'
    ], 403);
}

// Pole is_active jest wykorzystywane wyłącznie do kontroli dostępu; odpowiedź API pozostaje bez zmian.
unset($user['is_active']);

// Kontekst planu pobieramy dopiero po potwierdzeniu aktywności i roli administratora w bazie.
$planContext = plan_features_get_context($tenantId);

$brandingResult = admin_bootstrap_request(
    $supabaseUrl
        . '/rest/v1/tenant_branding?select=client_name,client_number,admin_theme,service_title_front,logo_url_front,favicon_url_front,reservations_style,calendar_front_style,calendar_form_fields'
        . '&tenant_id=eq.' . rawurlencode($tenantId)
        . '&limit=1',
    $supabaseKey,
    $schema
);

if (!$brandingResult['ok']) {
    // Błąd PostgREST nie może być interpretowany przez frontend jako wygaśnięcie sesji.
    admin_bootstrap_log_backend_error('branding', $brandingResult);
    admin_bootstrap_json([
        'success' => false,
        'error' => 'Usługa chwilowo niedostępna.'
    ], 502);
}

$branding = admin_bootstrap_first_row($brandingResult);

if (is_array($branding)) {
    $branding['logo_url_front'] = branding_asset_public_url((string)($branding['logo_url_front'] ?? ''), $tenantId, 'logo');
    $branding['favicon_url_front'] = branding_asset_public_url((string)($branding['favicon_url_front'] ?? ''), $tenantId, 'favicon');
}

admin_bootstrap_json([
    'success' => true,
    'user' => $user,
    'branding' => $branding,
    'public_identity' => public_response_identity(is_array($branding) ? $branding : null),
    'plan_context' => $planContext,
    'sections' => admin_bootstrap_sections($planContext),
]);
