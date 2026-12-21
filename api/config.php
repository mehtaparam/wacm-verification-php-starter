<?php
/**
 * WACM Verification API Proxy: Discover Configuration
 * Endpoint: GET /api/config.php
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

try {
    $result = wacm_config();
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
