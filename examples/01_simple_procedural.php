<?php
/**
 * Example 1: Simple Procedural Usage
 * Run via CLI: php examples/01_simple_procedural.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

use Wacm\Verification\WacmVerification;

echo "=== WACM Verification - Procedural Integration Demo ===\n\n";

$formattedPhone = wacm_format_phone('+919876543210', '91');
echo "1. Target Phone: {$formattedPhone}\n";

echo "2. Requesting OTP via WhatsApp...\n";
$requestResponse = wacm_request($formattedPhone, [
    'channel' => 'whatsapp',
    'purpose' => 'login',
]);

if (wacm_is_cached_verification($requestResponse)) {
    echo "✅ Already verified via WACM verification cache! No new OTP needed.\n";
    exit(0);
}

if (empty($requestResponse['success']) || empty($requestResponse['request_id'])) {
    echo "❌ Verification Request Failed!\n";
    echo "Error: " . ($requestResponse['error'] ?? 'Unknown error') . "\n";
    exit(1);
}

$requestId = (string) $requestResponse['request_id'];
$waUrl = WacmVerification::extractOneClickUrl($requestResponse);

echo "✅ Request Dispatched Successfully!\n";
echo "   Request ID: {$requestId}\n";
if ($waUrl) {
    echo "   1-Click WhatsApp URL: {$waUrl}\n";
}

// In a real web app, $code comes from user input: $_POST['otp_code']
$userEnteredCode = '123456';
echo "\n3. Verifying entered OTP for Request ID: {$requestId}...\n";
$verifyResponse = wacm_verify($requestId, $userEnteredCode);

if (!empty($verifyResponse['verified'])) {
    echo "🎉 Verification Successful!\n";
    echo "   Trust Key: " . ($verifyResponse['trust_key'] ?? 'N/A') . "\n";
} else {
    echo "❌ Verification Failed: " . ($verifyResponse['message'] ?? $verifyResponse['error'] ?? 'Code mismatch or expired') . "\n";
}
