<?php
/**
 * WACM Verification API Proxy: Validate Code
 * Endpoint: POST /api/verify.php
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

$requestId = trim((string) ($input['request_id'] ?? ''));
$code = trim((string) ($input['code'] ?? ''));

if ($requestId === '' || $code === '') {
    http_response_code(422);
    echo json_encode([
        'verified' => false,
        'success' => false,
        'error' => 'Validation error: Both request_id and code are mandatory fields.',
    ]);
    exit;
}

try {
    $result = wacm_verify($requestId, $code);

    if (!empty($result['verified'])) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (($_SESSION['wacm_verified_request_id'] ?? null) !== $requestId) {
            session_regenerate_id(true);
            $_SESSION['wacm_verified_request_id'] = $requestId;
        }
        $_SESSION['wacm_verified'] = true;
        $_SESSION['wacm_trust_key'] = $result['trust_key'] ?? null;
        $_SESSION['wacm_verified_at'] = time();

        $result['session_authenticated'] = true;
    }

    http_response_code(wacm_http_status($result['http_code'] ?? 200));
    echo json_encode($result);
} catch (\Throwable $e) {
    $isDebug = defined('WACM_DEBUG') && WACM_DEBUG;
    http_response_code(500);
    echo json_encode([
        'verified' => false,
        'success' => false,
        'error' => $isDebug ? ('Internal server error: ' . $e->getMessage()) : 'Internal server error.',
    ]);
}
