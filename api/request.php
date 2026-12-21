<?php
/**
 * WACM Verification API Proxy: Request Verification
 * Endpoint: POST /api/request.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

header('Content-Type: application/json; charset=utf-8');
wacm_send_cors_headers(['POST', 'OPTIONS']);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed. Use POST.']);
    exit;
}

$rawInput = file_get_contents('php://input');
$input = json_decode((string) $rawInput, true);
if (!is_array($input)) {
    $input = $_POST;
}

$identifier = trim((string) ($input['identifier'] ?? $input['recipient'] ?? $input['phone'] ?? ''));
if ($identifier === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error' => 'Validation error: The identifier field is mandatory (phone or email).',
    ]);
    exit;
}

try {
    $result = wacm_request($identifier, [
        'channel'       => $input['channel'] ?? null,
        'purpose'       => $input['purpose'] ?? null,
        'silent'        => isset($input['silent']) ? filter_var($input['silent'], FILTER_VALIDATE_BOOLEAN) : null,
        'profile_id'    => $input['profile_id'] ?? null,
        'trust_key'     => $input['trust_key'] ?? null,
        'captcha_token' => $input['captcha_token'] ?? null,
    ]);

    http_response_code(wacm_http_status($result['http_code'] ?? 200));
    echo json_encode($result);
} catch (\Throwable $e) {
    $isDebug = defined('WACM_DEBUG') && WACM_DEBUG;
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $isDebug ? ('Internal server error: ' . $e->getMessage()) : 'Internal server error.',
    ]);
}
