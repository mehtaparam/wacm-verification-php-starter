<?php
/**
 * Example 5: Standalone Webhook Handler (Fail-Closed HMAC-SHA256)
 *
 * Copy this endpoint to your production app and register its HTTPS URL in:
 *   WACM Dashboard -> Verification -> Webhooks
 *
 * Local test (with PHP built-in server running on port 8000):
 *   SECRET="vsec_your_real_or_test_secret"
 *   BODY='{"event":"verification.successful","data":{"request_id":"req-123","identifier":"+919876543210"}}'
 *   SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$SECRET" -binary | base64)
 *   curl -i -X POST http://127.0.0.1:8000/examples/05_webhook_handler.php \
 *     -H "Content-Type: application/json" \
 *     -H "X-Webhook-Event: verification.successful" \
 *     -H "X-Signature: $SIG" \
 *     -d "$BODY"
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

use Wacm\Verification\WacmVerification;

header('Content-Type: application/json; charset=UTF-8');

// 1. Only accept server-to-server POST requests (do NOT emit CORS headers).
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed. Use POST.']);
    exit;
}

// 2. Read the exact raw request body before any JSON decoding (HMAC depends on byte equality).
$rawBody = file_get_contents('php://input') ?: '';
if ($rawBody === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Empty webhook payload.']);
    exit;
}

// 3. Resolve signing secret (dedicated WACM_WEBHOOK_SECRET takes precedence over WACM_SECRET_KEY).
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

// Fail closed: never process unverified webhooks when no signing secret is configured.
if ($webhookSecret === null) {
    http_response_code(500);
    echo json_encode(['error' => 'Webhook signing secret is not configured. Set WACM_WEBHOOK_SECRET or WACM_SECRET_KEY.']);
    exit;
}

// 4. Verify timing-safe HMAC-SHA256 signature (accepts X-Signature or X-WACM-Signature).
$signature = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? $_SERVER['HTTP_X_WACM_SIGNATURE'] ?? '');
$wacm = new WacmVerification();
if (!$wacm->verifyWebhookSignature($rawBody, $signature, $webhookSecret)) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid webhook signature.']);
    exit;
}

// 5. Decode JSON payload safely.
$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON payload.']);
    exit;
}

$event = (string) ($payload['event'] ?? ($_SERVER['HTTP_X_WEBHOOK_EVENT'] ?? 'unknown'));
$requestId = $payload['data']['request_id'] ?? ($payload['request_id'] ?? null);
$identifier = $payload['data']['identifier'] ?? ($payload['identifier'] ?? null);
$timestamp = $payload['timestamp'] ?? null;

// 6. Handle events idempotently (safe to receive retries with the same request_id).
switch ($event) {
    case 'verification.requested':
        // Example: record outbound attempt for audit/analytics.
        break;

    case 'verification.successful':
        // Example PDO idempotent update:
        // $stmt = $pdo->prepare(
        //     'UPDATE verification_sessions SET status = "verified", verified_at = NOW()
        //      WHERE request_id = :request_id AND status != "verified"'
        // );
        // $stmt->execute([':request_id' => $requestId]);
        break;

    case 'verification.failed':
        // Example: increment fraud/failure metrics or notify monitoring.
        break;

    default:
        // Acknowledge unknown future event types with 200 so WACM does not retry needlessly.
        break;
}

// 7. Return 200 quickly (do heavy work asynchronously via a queue/cron job if needed).
http_response_code(200);
echo json_encode([
    'received' => true,
    'event' => $event,
    'request_id' => $requestId,
    'identifier' => $identifier,
    'timestamp' => $timestamp,
]);
