<?php
/**
 * Example 1: Simple Procedural Usage
 *
 * Run via CLI:
 *   php examples/01_simple_procedural.php
 *   php examples/01_simple_procedural.php +919876543210 login
 *   php examples/01_simple_procedural.php user@example.com signup
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

echo "=== WACM Verification - Procedural Integration Demo ===\n\n";

// Optional CLI args: [phone_or_email] [purpose]
$rawIdentifier = isset($argv[1]) && trim($argv[1]) !== '' ? trim($argv[1]) : '+919876543210';
$purpose = isset($argv[2]) && trim($argv[2]) !== '' ? trim($argv[2]) : 'login';

$isEmail = strpos($rawIdentifier, '@') !== false;
$identifier = $isEmail ? strtolower($rawIdentifier) : wacm_format_phone($rawIdentifier, '91');
$channel = $isEmail ? 'email' : 'whatsapp';

echo "1. Target: {$identifier} (channel: {$channel}, purpose: {$purpose})\n";

// Step 1 (in a web app, run when the user submits their phone/email form):
echo "2. Requesting OTP via {$channel}...\n";
$requestResponse = wacm_request($identifier, [
    'channel' => $channel,
    'purpose' => $purpose,
]);

// If WACM recently verified this identifier+purpose, no new OTP is sent.
if (wacm_is_cached_verification($requestResponse)) {
    echo "✅ Already verified via WACM verification cache! No new OTP needed.\n";
    // In a web app: session_regenerate_id(true); $_SESSION['verified'] = true;
    exit(0);
}

if (empty($requestResponse['success']) || empty($requestResponse['request_id'])) {
    echo "❌ Verification Request Failed!\n";
    echo "Error: " . ($requestResponse['error'] ?? 'Unknown error') . "\n";
    exit(1);
}

$requestId = (string) $requestResponse['request_id'];
$waUrl = wacm_extract_one_click_url($requestResponse);

echo "✅ Request Dispatched Successfully!\n";
echo "   Request ID: {$requestId}\n";
if (!empty($requestResponse['reused'])) {
    echo "   Reused:     true (active OTP extended and resent)\n";
}
if ($waUrl) {
    echo "   1-Click WhatsApp URL: {$waUrl}\n";
}

// Step 2 (in a web app, store $requestId in $_SESSION and read $code from $_POST['otp_code']):
$userEnteredCode = '123456';
echo "\n3. Verifying entered OTP for Request ID: {$requestId}...\n";
$verifyResponse = wacm_verify($requestId, $userEnteredCode);

if (!empty($verifyResponse['verified'])) {
    echo "🎉 Verification Successful!\n";
    echo "   Trust Key: " . ($verifyResponse['trust_key'] ?? 'N/A') . "\n";
    // In a web app: session_regenerate_id(true); $_SESSION['user_identifier'] = $identifier;
} else {
    echo "❌ Verification Failed: " . ($verifyResponse['message'] ?? $verifyResponse['error'] ?? 'Code mismatch or expired') . "\n";
}
