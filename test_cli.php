<?php
/**
 * WACM Verification Hub - Command Line Test Tool (Core PHP)
 *
 * Usage:
 *   php test_cli.php
 *   php test_cli.php --phone=+919876543210
 *   php test_cli.php --email=user@example.com
 *   php test_cli.php --config-only
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    die("This tool can only be executed via the CLI.\n");
}

require_once __DIR__ . '/src/helpers.php';
wacm_load_config(__DIR__);

use Wacm\Verification\WacmVerification;

$cGreen = "\033[32m";
$cRed = "\033[31m";
$cYellow = "\033[33m";
$cCyan = "\033[36m";
$cBold = "\033[1m";
$cReset = "\033[0m";

echo "\n" . $cBold . $cCyan . "==================================================" . $cReset . "\n";
echo $cBold . $cCyan . "   WACM Verification Hub - PHP Starter CLI Test   " . $cReset . "\n";
echo $cBold . $cCyan . "==================================================" . $cReset . "\n\n";

echo "Current Configuration:\n";
echo " • Base URL:     " . WACM_BASE_URL . "\n";
echo " • Public Key:   " . (WacmVerification::isPlaceholderKey(WACM_PUBLIC_KEY) ? $cYellow . WACM_PUBLIC_KEY . ' (Placeholder)' . $cReset : substr(WACM_PUBLIC_KEY, 0, 10) . '...') . "\n";
echo " • Secret Key:   " . (WacmVerification::isPlaceholderSecret(WACM_SECRET_KEY) ? $cYellow . 'Not configured (unsigned requests)' . $cReset : 'Configured (HMAC active)') . "\n";
echo " • Default Ch.:  " . WACM_DEFAULT_CHANNEL . "\n\n";

$client = wacm_client();

echo $cBold . "Step 1: Testing Connection to WACM (/config)..." . $cReset . "\n";
$config = $client->getConfig();

$configOk = (($config['status'] ?? '') === 'active' || isset($config['channels']));
if ($configOk) {
    echo " {$cGreen}✓ Connection successful!{$cReset}\n";
    if (!empty($config['profile_name'])) {
        echo "   Profile:         " . $config['profile_name'] . "\n";
    }
    if (isset($config['channels'])) {
        echo "   Active Channels: " . implode(', ', (array) $config['channels']) . "\n";
    }
    if (isset($config['otp']['length'])) {
        echo "   OTP Rules:       {$config['otp']['length']} chars ({$config['otp']['type']}), expires in {$config['otp']['expiry_seconds']}s\n";
    }
} else {
    $errorText = (string) ($config['error'] ?? '');
    $httpCode = (int) ($config['http_code'] ?? 0);
    echo " {$cRed}✗ Connection check failed (HTTP {$httpCode}).{$cReset}\n";
    echo "   Response: " . json_encode($config) . "\n";
    if (stripos($errorText, 'signature') !== false) {
        echo "   Hint: Public key was accepted, but HMAC signature failed. Check WACM_SECRET_KEY (exact 64 chars after vsec_) and confirm server clock is synced via NTP (max 300s skew).\n\n";
    } elseif ($httpCode === 0) {
        echo "   Hint: Network error reaching WACM_BASE_URL. Check outbound HTTPS connectivity, DNS, and firewall rules.\n\n";
    } else {
        echo "   Hint: Copy config.example.php to config.php and verify WACM_PUBLIC_KEY (vpub_...).\n\n";
    }
}

$options = getopt('', ['phone:', 'email:', 'config-only']);
if (isset($options['config-only'])) {
    echo "\nFinished config test. Exiting.\n";
    exit($configOk ? 0 : 1);
}

$identifier = $options['phone'] ?? ($options['email'] ?? null);
if (empty($identifier)) {
    echo "\nEnter target phone (+919876543210) or email: ";
    $identifier = trim((string) fgets(STDIN));
}

if ($identifier === '') {
    echo "No identifier entered. Exiting.\n";
    exit(0);
}

$isEmail = strpos($identifier, '@') !== false;
$formatted = $isEmail ? strtolower(trim($identifier)) : wacm_format_phone($identifier, '91');
$channel = $isEmail ? 'email' : WACM_DEFAULT_CHANNEL;
echo "\nTarget: {$cCyan}{$formatted}{$cReset} ({$channel})\n\n";

echo $cBold . "Step 2: Dispatching Verification Request..." . $cReset . "\n";
$req = $client->request($formatted, [
    'channel' => $channel,
    'purpose' => 'cli_test',
]);

if (WacmVerification::isCachedVerification($req)) {
    echo " {$cGreen}✓ Already verified via WACM verification cache! No new OTP needed.{$cReset}\n\n";
    exit(0);
}

if (empty($req['success']) || empty($req['request_id'])) {
    echo " {$cRed}✗ Request failed:{$cReset}\n";
    print_r($req);
    exit(1);
}

$requestId = (string) $req['request_id'];
$waUrl = WacmVerification::extractOneClickUrl($req);

echo " {$cGreen}✓ Request created successfully!{$cReset}\n";
echo "   Request ID: {$cBold}{$requestId}{$cReset}\n";
echo "   Channel:    {$channel}\n";
if (!empty($req['reused'])) {
    echo "   Reused:     {$cYellow}true (active OTP extended){$cReset}\n";
}
if ($waUrl) {
    echo "   WhatsApp 1-Click URL: {$cCyan}{$waUrl}{$cReset}\n";
}
echo "\n";

while (true) {
    echo $cBold . "Actions:" . $cReset . "\n";
    echo " [1] Enter OTP to verify\n";
    echo " [2] Check session status (poll)\n";
    echo " [3] Resend OTP\n";
    echo " [4] Exit\n";
    echo "Select option [1-4]: ";
    $choice = trim((string) fgets(STDIN));

    switch ($choice) {
        case '1':
            echo "\nEnter OTP code received: ";
            $code = trim((string) fgets(STDIN));
            echo "Verifying code...\n";
            $vRes = $client->verify($requestId, $code);

            if (!empty($vRes['verified'])) {
                echo "\n {$cGreen}{$cBold}🎉 VERIFICATION SUCCESSFUL!{$cReset}\n";
                echo "   Trust Key: {$cCyan}" . ($vRes['trust_key'] ?? 'N/A') . "{$cReset}\n\n";
                exit(0);
            }
            echo " {$cRed}✗ Verification failed: " . ($vRes['message'] ?? $vRes['error'] ?? 'Incorrect code') . "{$cReset}\n\n";
            break;

        case '2':
            echo "Checking status for request {$requestId}...\n";
            $sRes = $client->status($requestId);
            $status = $sRes['status'] ?? 'pending';
            $isVerified = !empty($sRes['is_verified']);

            echo " Status: " . ($isVerified ? "{$cGreen}VERIFIED{$cReset}" : "{$cYellow}{$status}{$cReset}") . "\n\n";
            if ($isVerified) {
                echo " {$cGreen}{$cBold}Session has been verified!{$cReset}\n\n";
                exit(0);
            }
            break;

        case '3':
            echo "Requesting OTP resend...\n";
            $rRes = $client->resend($requestId);
            if (!empty($rRes['success'])) {
                echo " {$cGreen}✓ Resend initiated successfully!{$cReset}\n\n";
            } else {
                echo " {$cYellow}ℹ Resend notice: " . ($rRes['message'] ?? $rRes['error'] ?? 'Cooldown active') . "{$cReset}\n\n";
            }
            break;

        case '4':
        default:
            echo "Exiting test CLI.\n";
            exit(0);
    }
}
