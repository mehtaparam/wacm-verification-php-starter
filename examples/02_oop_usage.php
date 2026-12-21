<?php
/**
 * Example 2: Object-Oriented (OOP) SDK Usage
 *
 * Run via CLI:
 *   php examples/02_oop_usage.php
 *   php examples/02_oop_usage.php +919876543210 login
 *   php examples/02_oop_usage.php user@example.com signup
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

use Wacm\Verification\WacmVerification;

echo "=== WACM Verification - Object-Oriented (OOP) SDK Demo ===\n\n";

$wacm = new WacmVerification([
    // 'base_url'       => 'https://app.wacm.in/api/v1/verification',
    // 'public_key'     => 'vpub_...',
    // 'secret_key'     => 'vsec_...',
    // 'webhook_secret' => '', // optional dedicated webhook signing secret
    'timeout' => 15,
    'debug'   => false,
]);

// Optional CLI args: [phone_or_email] [purpose]
$rawIdentifier = isset($argv[1]) && trim($argv[1]) !== '' ? trim($argv[1]) : '+919876543210';
$purpose = isset($argv[2]) && trim($argv[2]) !== '' ? trim($argv[2]) : 'login';
$isEmail = strpos($rawIdentifier, '@') !== false;
$channel = $isEmail ? 'email' : 'whatsapp';

echo "1. Checking Hub Configuration...\n";
$config = $wacm->getConfig();
if (($config['status'] ?? '') === 'active' || isset($config['channels'])) {
    echo "✅ Hub Config retrieved successfully!\n";
    echo "   Profile: " . ($config['profile_name'] ?? 'Default') . "\n";
    echo "   Available channels: " . implode(', ', $config['channels'] ?? ['whatsapp', 'email']) . "\n";
    echo "   OTP expiry: " . ($config['otp']['expiry_seconds'] ?? 300) . " seconds\n\n";
} else {
    echo "⚠️ Warning: Could not retrieve config (check your vpub_ / vsec_ keys).\n\n";
}

echo "2. Requesting Verification for {$rawIdentifier} (channel: {$channel}, purpose: {$purpose})...\n";

$requestResult = $wacm->request($rawIdentifier, [
    'channel' => $channel,
    'purpose' => $purpose,
]);

if (WacmVerification::isCachedVerification($requestResult)) {
    echo "✅ Already verified via WACM verification cache! No new OTP needed.\n";
    exit(0);
}

if (empty($requestResult['success']) || empty($requestResult['request_id'])) {
    echo "❌ Verification Request failed:\n";
    print_r($requestResult);
    exit(1);
}

$requestId = (string) $requestResult['request_id'];
echo "✅ Verification Session Created! Request ID: {$requestId}\n";

$waUniversalUrl = WacmVerification::extractOneClickUrl($requestResult);
$waIntentUrl = WacmVerification::extractOneClickIntentUrl($requestResult);
if ($waUniversalUrl) {
    echo "   1-Click Universal URL: {$waUniversalUrl}\n";
}
if ($waIntentUrl) {
    echo "   1-Click Intent URL:    {$waIntentUrl}\n";
}
echo "\n";

echo "3. Querying Verification Status...\n";
$statusResult = $wacm->status($requestId);
echo "   Current Status: " . ($statusResult['status'] ?? 'pending') . "\n";
echo "   Is Verified: " . (!empty($statusResult['is_verified']) ? 'YES' : 'NO') . "\n\n";

echo "4. Resending OTP for same session...\n";
$resendResult = $wacm->resend($requestId);
if (!empty($resendResult['success'])) {
    echo "✅ Resend initiated successfully!\n";
} else {
    echo "ℹ️ Resend response: " . ($resendResult['message'] ?? $resendResult['error'] ?? 'Cooldown active') . "\n";
}

echo "\n5. Validating sample OTP code...\n";
$verifyResult = $wacm->verify($requestId, '987654');
if (!empty($verifyResult['verified'])) {
    echo "🎉 SUCCESS! Trust Key: " . ($verifyResult['trust_key'] ?? 'N/A') . "\n";
} else {
    echo "❌ Code validation failed: " . ($verifyResult['message'] ?? $verifyResult['error'] ?? 'Invalid code') . "\n";
}
