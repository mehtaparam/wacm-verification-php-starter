<?php
/**
 * WACM Verification API Proxy: Check Status & Consume Trust Key
 * Endpoint: GET /api/status.php?request_id=...
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

header('Content-Type: application/json; charset=utf-8');
wacm_send_cors_headers(['GET', 'OPTIONS']);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed. Use GET.']);
    exit;
}

$requestId = trim((string) ($_GET['request_id'] ?? ''));
if ($requestId === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error' => 'Validation error: The request_id parameter is mandatory.',
    ]);
    exit;
}

try {
    $result = wacm_status($requestId);

    if (!empty($result['is_verified'])) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (($_SESSION['wacm_verified_request_id'] ?? null) !== $requestId) {
            session_regenerate_id(true);
            $_SESSION['wacm_verified_request_id'] = $requestId;
        }
        $_SESSION['wacm_verified'] = true;
        $_SESSION['wacm_trust_key'] = $result['trust_key'] ?? null;
        $_SESSION['wacm_identifier'] = $result['identifier'] ?? null;
        $_SESSION['wacm_verified_at'] = time();

        $result['session_authenticated'] = true;
    }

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
