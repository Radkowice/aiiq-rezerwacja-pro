<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/session.php';
require_once __DIR__ . '/../helpers/csrf.php';
require_once __DIR__ . '/../helpers/security.php';
require_once __DIR__ . '/../helpers/public_response.php';
require_once __DIR__ . '/../helpers/plan_features.php';
require_once __DIR__ . '/../system/tenant.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

start_secure_session();

function service_settings_security_event(string $eventKey, string $reason, int $responseStatus = 200, string $result = 'success', string $severity = 'medium', string $stage = ''): void
{
    $details = ['reason' => $reason];
    if ($stage !== '') {
        $details['stage'] = $stage;
    }

    security_log_event($eventKey, [
        'action_key' => 'system_service_settings',
        'endpoint' => '/api/system/service-settings.php',
        'http_method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
        'actor_type' => 'tenant_user',
        'tenant_id' => (string) ($_SESSION['user']['tenant_id'] ?? ''),
        'user_id' => (string) ($_SESSION['user']['id'] ?? ''),
        'severity' => $severity,
        'response_status' => $responseStatus,
        'result' => $result,
        'details' => $details,
    ]);
}
if (!isset($_SESSION['user']['tenant_id'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Brak autoryzacji'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$tenantId = (string) $_SESSION['user']['tenant_id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$planContext = plan_features_get_context($tenantId);
$servicePaymentsAllowed = tenant_has_feature($tenantId, 'online_payments') && tenant_has_feature($tenantId, 'payu');

$supabaseUrl = rtrim(getenv('SUPABASE_URL') ?: '', '/');
$serviceRoleKey = getenv('SUPABASE_SERVICE_ROLE_KEY') ?: '';
$schema = getenv('SUPABASE_DB_SCHEMA') ?: 'public';

if ($supabaseUrl === '' || $serviceRoleKey === '') {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Brak konfiguracji Supabase w ENV'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!session_tenant_matches_current_host($supabaseUrl, $serviceRoleKey, $schema)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Sesja nie pasuje do domeny'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Zapis ustawien firmy wymaga administratora i waznego tokenu CSRF.
if ($method === 'POST') {
    $userId = (string) ($_SESSION['user']['id'] ?? '');
    $role = (string) ($_SESSION['user']['role'] ?? '');

    if ($userId === '' || !in_array($role, ['admin', 'administrator'], true)) {
        service_settings_security_event(
            'system_service_settings_save_denied',
            'role_forbidden',
            403,
            'denied',
            'medium',
            'authorization'
        );

        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Brak uprawnień',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    require_csrf_token();
}

function sendServiceSettingsJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode(public_response_sanitize($payload), JSON_UNESCAPED_UNICODE);
    exit;
}

function normalizeServiceText($value, int $maxLength = 500): ?string
{
    if ($value === null) {
        return null;
    }

    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            return mb_substr($value, 0, $maxLength, 'UTF-8');
        }

        return $value;
    }

    if (strlen($value) > $maxLength) {
        return substr($value, 0, $maxLength);
    }

    return $value;
}

function requireServiceText(array $input, string $key, string $label, int $maxLength = 500): string
{
    $value = normalizeServiceText($input[$key] ?? null, $maxLength);

    if ($value === null) {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Uzupełnij wymagane dane firmy',
            'field' => $key,
            'label' => $label
        ], 422);
    }

    return $value;
}

function validateCompanyEmail(string $email): void
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Podaj poprawny adres e-mail firmy',
            'field' => 'company_email',
            'label' => 'E-mail firmy'
        ], 422);
    }
}

function validateCompanyContactPhone(string $phone): void
{
    if ($phone === '' || !preg_match('/^[0-9\s+\-()]+$/', $phone)) {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Telefon firmowy może zawierać tylko cyfry, spacje, plus, minus i nawiasy',
            'field' => 'company_phone',
            'label' => 'Telefon firmowy'
        ], 422);
    }
}

function serviceSettingsSupabaseRequest(
    string $method,
    string $url,
    string $serviceRoleKey,
    string $schema,
    ?array $payload = null
): array {
    $ch = curl_init($url);

    $headers = [
        'apikey: ' . $serviceRoleKey,
        'Authorization: Bearer ' . $serviceRoleKey,
        'Content-Type: application/json',
        'Accept: application/json',
        'Prefer: resolution=merge-duplicates,return=representation',
        'Accept-Profile: ' . $schema,
        'Content-Profile: ' . $schema,
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
    ]);

    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    curl_close($ch);

    return [
        'ok' => $curlError === '' && $httpCode >= 200 && $httpCode < 300,
        'status' => $httpCode,
        'error' => $curlError,
        'body' => $response,
        'json' => json_decode((string) $response, true),
    ];
}

// Odczyt GET wymaga poprawnej listy PostgREST, a nie dowolnego JSON 2xx.
function serviceSettingsReadRows(array $result, string $tenantId): ?array
{
    if (empty($result['ok']) || !is_string($result['body'] ?? null)) {
        return null;
    }

    $decoded = json_decode($result['body']);
    if (!is_array($decoded) || count($decoded) > 1) {
        return null;
    }

    foreach ($decoded as $row) {
        if (!($row instanceof stdClass) || get_object_vars($row) === []) {
            return null;
        }
        // select=* zawiera identyfikator tenanta i pola wymagane przez formularz.
        if (($row->tenant_id ?? null) !== $tenantId) {
            return null;
        }
        foreach (['service_name', 'payment_required', 'price_amount', 'price_currency'] as $key) {
            if (!property_exists($row, $key)) {
                return null;
            }
        }
        if (!is_bool($row->payment_required)
            || ($row->service_name !== null && !is_string($row->service_name))
            || ($row->price_currency !== null && !is_string($row->price_currency))
            || ($row->price_amount !== null && !is_numeric($row->price_amount))) {
            return null;
        }
    }

    $rows = json_decode($result['body'], true);
    return is_array($rows) && array_is_list($rows) ? $rows : null;
}

function serviceSettingsPublicSettings($settings): ?array
{
    if (!is_array($settings)) {
        return null;
    }

    $allowedFields = [
        'client_name',
        'company_name',
        'company_full_name',
        'company_owner_name',
        'company_tax_id',
        'company_address',
        'company_email',
        'company_phone',
        'service_name',
        'service_description',
        'price_amount',
        'price_currency',
        'payment_required',
        'payment_time_limit_value',
        'payment_time_limit_unit',
        'payment_message',
    ];

    $publicSettings = [];

    foreach ($allowedFields as $field) {
        if (array_key_exists($field, $settings)) {
            $publicSettings[$field] = $settings[$field];
        }
    }

    return $publicSettings;
}

if ($method === 'GET') {
    // Przy nieznanym planie nie zwracamy sukcesu z okrojonymi ustawieniami płatności.
    if (!empty($planContext['temporary_error'])) {
        header('Cache-Control: no-store');
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'temporary_unavailable',
            'message' => 'Nie można chwilowo potwierdzić uprawnień. Spróbuj ponownie za moment.',
        ], 503);
    }

    $url = $supabaseUrl
        . '/rest/v1/tenant_service_settings'
        . '?tenant_id=eq.' . urlencode($tenantId)
        . '&select=*'
        . '&limit=1';

    $result = serviceSettingsSupabaseRequest(
        'GET',
        $url,
        $serviceRoleKey,
        $schema
    );

    $rows = serviceSettingsReadRows($result, $tenantId);
    if ($rows === null) {
        // Nie odblokowujemy zapisu ustawień na podstawie błędnego obiektu 200.
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'temporary_unavailable',
        ], 503);
    }

    $settings = $rows[0] ?? null;

    sendServiceSettingsJson([
        'success' => true,
        'settings' => serviceSettingsPublicSettings($settings),
        'plan_context' => $planContext,
    ]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Brak danych wejściowych'
        ], 400);
    }
    
    
    $section = (string) ($input['section'] ?? '');

    // Brak pewności planu blokuje zapis sekcji usługi przed jakąkolwiek mutacją.
    if ($section !== 'company_contact' && !empty($planContext['temporary_error'])) {
        header('Cache-Control: no-store');
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'temporary_unavailable',
            'message' => 'Nie można chwilowo potwierdzić uprawnień. Spróbuj ponownie za moment.',
        ], 503);
    }

    if ($section === 'company_contact') {
        $forbiddenFields = [
            'client_name',
            'company_full_name',
            'company_owner_name',
            'company_tax_id',
            'client_number',
            'company_id',
            'tenant_id',
            'user_email',
            'user_role',
            'email',
            'role',
        ];

        foreach ($forbiddenFields as $field) {
            if (array_key_exists($field, $input)) {
                sendServiceSettingsJson([
                    'success' => false,
                    'error' => 'Tego pola nie można zapisać w zakładce Informacje',
                    'field' => $field,
                ], 400);
            }
        }

        $companyAddress = requireServiceText($input, 'company_address', 'Adres firmy', 500);
        $companyEmail = requireServiceText($input, 'company_email', 'E-mail firmy', 255);
        $companyPhone = requireServiceText($input, 'company_phone', 'Telefon firmowy', 50);

        validateCompanyEmail($companyEmail);
        validateCompanyContactPhone($companyPhone);

        $payload = [[
            'tenant_id' => $tenantId,
            'company_address' => $companyAddress,
            'company_email' => $companyEmail,
            'company_phone' => $companyPhone,
            'updated_at' => gmdate('c'),
        ]];

        $url = $supabaseUrl
            . '/rest/v1/tenant_service_settings'
            . '?on_conflict=tenant_id';

        $result = serviceSettingsSupabaseRequest(
            'POST',
            $url,
            $serviceRoleKey,
            $schema,
            $payload
        );

        if (!$result['ok']) {
            service_settings_security_event('system_service_settings_save_failed', 'company_contact_save_failed', 500, 'failed', 'medium', 'company_contact');
            sendServiceSettingsJson([
                'success' => false,
                'error' => 'Nie udało się zapisać danych firmy',
            ], 500);
        }

        $saved = $result['json'][0] ?? $payload[0];

        service_settings_security_event('system_service_settings_save_success', 'company_contact_save_success', 200, 'success', 'medium', 'company_contact');

        sendServiceSettingsJson([
            'success' => true,
            'message' => 'Dane firmy zostały zapisane.',
            'settings' => serviceSettingsPublicSettings($saved),
        ]);
    }
$isCompanyInfoSave = array_key_exists('company_full_name', $input)
    || array_key_exists('company_owner_name', $input)
    || array_key_exists('company_tax_id', $input)
    || array_key_exists('company_address', $input)
    || array_key_exists('company_email', $input)
    || array_key_exists('company_phone', $input);

$companyPayload = [];

if ($isCompanyInfoSave) {
    $companyFullName = requireServiceText($input, 'company_full_name', 'Pełna nazwa firmy', 255);
    $companyOwnerName = requireServiceText($input, 'company_owner_name', 'Imię i nazwisko', 150);
    $companyTaxId = requireServiceText($input, 'company_tax_id', 'NIP', 50);
    $companyAddress = requireServiceText($input, 'company_address', 'Adres firmy', 500);
    $companyEmail = requireServiceText($input, 'company_email', 'E-mail firmy', 255);
    $companyPhone = requireServiceText($input, 'company_phone', 'Telefon firmy', 50);

    validateCompanyEmail($companyEmail);

  }

    $priceAmountRaw = str_replace(',', '.', (string) ($input['price_amount'] ?? '0'));
    $priceAmount = $servicePaymentsAllowed && is_numeric($priceAmountRaw) ? (float) $priceAmountRaw : 0.0;

    if ($servicePaymentsAllowed && $priceAmount < 0) {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Cena nie może być ujemna.'
        ], 422);
    }

    $paymentTimeLimitRaw = $servicePaymentsAllowed ? ($input['payment_time_limit_value'] ?? 48) : 48;

    if (is_string($paymentTimeLimitRaw) && trim($paymentTimeLimitRaw) === '') {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Termin płatności musi być liczbą dodatnią.'
        ], 422);
    }

    $paymentTimeLimitValue = filter_var($paymentTimeLimitRaw, FILTER_VALIDATE_INT);

    if ($paymentTimeLimitValue === false || $paymentTimeLimitValue < 1) {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Termin płatności musi być liczbą dodatnią.'
        ], 422);
    }

    $paymentTimeLimitUnit = trim((string) ($input['payment_time_limit_unit'] ?? 'hours'));

    if (!in_array($paymentTimeLimitUnit, ['hours', 'days'], true)) {
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Jednostka terminu płatności musi mieć wartość hours albo days.'
        ], 422);
    }

    $priceCurrency = trim((string) ($input['price_currency'] ?? 'PLN'));

    if ($priceCurrency !== 'PLN') {
        $priceCurrency = 'PLN';
    }
$payloadItem = [
    'tenant_id' => $tenantId,

    'service_name' => normalizeServiceText($input['service_name'] ?? null, 255),
    'updated_at' => gmdate('c'),
];

if ($servicePaymentsAllowed) {
    $payloadItem['service_description'] = normalizeServiceText($input['service_description'] ?? null, 1500);
    $payloadItem['price_amount'] = $priceAmount;
    $payloadItem['price_currency'] = $priceCurrency;
    $payloadItem['payment_required'] = !empty($input['payment_required']);
    $payloadItem['payment_time_limit_value'] = $paymentTimeLimitValue;
    $payloadItem['payment_time_limit_unit'] = $paymentTimeLimitUnit;
    $payloadItem['payment_message'] = normalizeServiceText($input['payment_message'] ?? null, 1500);
}

$payload = [$payloadItem];

$payload[0] = array_merge($payload[0], $companyPayload);

    $url = $supabaseUrl
        . '/rest/v1/tenant_service_settings'
        . '?on_conflict=tenant_id';

    $result = serviceSettingsSupabaseRequest(
        'POST',
        $url,
        $serviceRoleKey,
        $schema,
        $payload
    );

    if (!$result['ok']) {
        service_settings_security_event('system_service_settings_save_failed', 'service_settings_save_failed', 500, 'failed', 'medium', 'service_settings');
        sendServiceSettingsJson([
            'success' => false,
            'error' => 'Nie udało się zapisać ustawień usługi',
        ], 500);
    }

    $saved = $result['json'][0] ?? $payload[0];

    service_settings_security_event('system_service_settings_save_success', 'service_settings_save_success', 200, 'success', 'medium', 'service_settings');

    sendServiceSettingsJson([
        'success' => true,
        'message' => 'Ustawienia usługi zostały zapisane.',
        'settings' => serviceSettingsPublicSettings($saved),
    ]);
}

sendServiceSettingsJson([
    'success' => false,
    'error' => 'Metoda niedozwolona'
], 405);
