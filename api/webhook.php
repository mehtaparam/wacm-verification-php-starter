<?php
/**
 * WACM Verification Hub - Webhook Receiver Endpoint
 *
 * Handles server-to-server events dispatched by WACM:
 * - verification.requested
 * - verification.successful
 * - verification.failed
 *
 * Verifies HMAC-SHA256 signature (X-Signature / X-WACM-Signature).
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

use Wacm\Verification\WacmVerification;

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed. POST is required.']);
    exit;
}

$rawPayload = file_get_contents('php://input') ?: '';
if ($rawPayload === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Empty webhook payload.']);
    exit;
}

$signature = $_SERVER['HTTP_X_SIGNATURE'] ?? $_SERVER['HTTP_X_WACM_SIGNATURE'] ?? '';

$secretCandidates = [
    defined('WACM_WEBHOOK_SECRET') ? (string) WACM_WEBHOOK_SECRET : null,
    getenv('WACM_WEBHOOK_SECRET') !== false ? (string) getenv('WACM_WEBHOOK_SECRET') : null,
    defined('WACM_SECRET_KEY') ? (string) WACM_SECRET_KEY : null,
    getenv('WACM_SECRET_KEY') !== false ? (string) getenv('WACM_SECRET_KEY') : null,
];

$webhookSecret = null;
foreach ($secretCandidates as $candidate) {
    if ($candidate !== null && !WacmVerification::isPlaceholderSecret($candidate)) {
        $webhookSecret = trim($candidate);
        break;
    }
}

if ($webhookSecret === null) {
    http_response_code(500);
    echo json_encode(['error' => 'Webhook signing secret is not configured. Set WACM_WEBHOOK_SECRET or WACM_SECRET_KEY.']);
    exit;
}

$wacm = new WacmVerification();
if (!$wacm->verifyWebhookSignature($rawPayload, $signature, $webhookSecret)) {
    if (defined('WACM_DEBUG') && WACM_DEBUG) {
        error_log('[WACM Webhook Warning] Signature verification failed or missing.');
    }
    http_response_code(401);
    echo json_encode(['error' => 'Invalid webhook signature.']);
    exit;
}

$data = json_decode($rawPayload, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON payload.']);
    exit;
}

$event = (string) ($data['event'] ?? 'unknown');
$requestId = $data['data']['request_id'] ?? ($data['request_id'] ?? null);
$identifier = $data['data']['identifier'] ?? ($data['identifier'] ?? ($data['recipient'] ?? null));

switch ($event) {
    case 'verification.requested':
        if (defined('WACM_DEBUG') && WACM_DEBUG) {
            error_log("[WACM Webhook] Requested: {$requestId}");
        }
        break;

    case 'verification.successful':
        // Mark identifier verified in your database
        if (defined('WACM_DEBUG') && WACM_DEBUG) {
            error_log("[WACM Webhook] Verified: {$requestId}");
        }
        break;

    case 'verification.failed':
        if (defined('WACM_DEBUG') && WACM_DEBUG) {
            error_log("[WACM Webhook] Failed: {$requestId}");
        }
        break;

    default:
        if (defined('WACM_DEBUG') && WACM_DEBUG) {
            error_log("[WACM Webhook] Unhandled event: {$event}");
        }
        break;
}

http_response_code(200);
echo json_encode([
    'received' => true,
    'event' => $event,
    'request_id' => $requestId,
    'identifier' => $identifier,
    'timestamp' => time(),
]);
