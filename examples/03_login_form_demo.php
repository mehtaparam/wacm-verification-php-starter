<?php
/**
 * Example 3: 2-Step HTML Login Form with Session Authentication & CSRF Protection
 *
 * Run in browser:
 *   php -S 127.0.0.1:8888 -t .
 *   Open http://127.0.0.1:8888/examples/03_login_form_demo.php
 */

declare(strict_types=1);
session_start();

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

use Wacm\Verification\WacmVerification;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = null;
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals((string) $_SESSION['csrf_token'], $submittedToken)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            header('Location: 03_login_form_demo.php');
            exit;
        } elseif ($action === 'reset') {
            unset($_SESSION['wacm_request_id'], $_SESSION['wacm_identifier'], $_SESSION['wacm_channel'], $_SESSION['wacm_wa_url']);
            header('Location: 03_login_form_demo.php');
            exit;
        } elseif ($action === 'send_otp') {
            $identifierInput = trim((string) ($_POST['identifier'] ?? ''));
            $channel = ($_POST['channel'] ?? 'whatsapp') === 'email' ? 'email' : 'whatsapp';

            if ($identifierInput === '') {
                $error = 'Please enter a valid phone number or email address.';
            } else {
                $formatted = strpos($identifierInput, '@') !== false
                    ? strtolower($identifierInput)
                    : wacm_format_phone($identifierInput, '91');

                $response = wacm_request($formatted, [
                    'channel' => strpos($identifierInput, '@') !== false ? 'email' : $channel,
                    'purpose' => 'login',
                ]);

                if (wacm_is_cached_verification($response)) {
                    session_regenerate_id(true);
                    $_SESSION['user_authenticated'] = true;
                    $_SESSION['user_identifier'] = $formatted;
                    $_SESSION['trust_key'] = $response['trust_key'] ?? null;
                    unset($_SESSION['wacm_request_id'], $_SESSION['wacm_identifier'], $_SESSION['wacm_channel'], $_SESSION['wacm_wa_url']);
                    $message = 'Already verified via WACM cache — signed in!';
                } elseif (!empty($response['success']) && !empty($response['request_id'])) {
                    $_SESSION['wacm_request_id'] = (string) $response['request_id'];
                    $_SESSION['wacm_identifier'] = $formatted;
                    $_SESSION['wacm_channel'] = strpos($identifierInput, '@') !== false ? 'email' : $channel;
                    $_SESSION['wacm_wa_url'] = WacmVerification::extractOneClickUrl($response);
                    $message = 'Verification code has been dispatched!';
                } else {
                    $error = $response['error'] ?? $response['message'] ?? 'Failed to send verification code. Check your API credentials.';
                }
            }
        } elseif ($action === 'verify_otp') {
            $code = trim((string) ($_POST['otp_code'] ?? ''));
            $requestId = (string) ($_SESSION['wacm_request_id'] ?? '');

            if ($code === '' || $requestId === '') {
                $error = 'Please enter the OTP code sent to you.';
            } else {
                $verifyRes = wacm_verify($requestId, $code);

                if (!empty($verifyRes['verified'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_authenticated'] = true;
                    $_SESSION['user_identifier'] = $_SESSION['wacm_identifier'] ?? '';
                    $_SESSION['trust_key'] = $verifyRes['trust_key'] ?? null;

                    unset($_SESSION['wacm_request_id'], $_SESSION['wacm_identifier'], $_SESSION['wacm_channel'], $_SESSION['wacm_wa_url']);
                    $message = 'Successfully authenticated!';
                } else {
                    $error = $verifyRes['message'] ?? $verifyRes['error'] ?? 'Incorrect or expired verification code.';
                }
            }
        } elseif ($action === 'check_status') {
            $requestId = (string) ($_SESSION['wacm_request_id'] ?? '');
            if ($requestId === '') {
                $error = 'No active verification session found.';
            } else {
                $statusRes = wacm_status($requestId);
                if (!empty($statusRes['is_verified'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_authenticated'] = true;
                    $_SESSION['user_identifier'] = $statusRes['identifier'] ?? ($_SESSION['wacm_identifier'] ?? '');
                    $_SESSION['trust_key'] = $statusRes['trust_key'] ?? null;
                    unset($_SESSION['wacm_request_id'], $_SESSION['wacm_identifier'], $_SESSION['wacm_channel'], $_SESSION['wacm_wa_url']);
                    $message = 'Verified via WhatsApp 1-Click!';
                } else {
                    $currentStatus = (string) ($statusRes['status'] ?? 'pending');
                    $error = $statusRes['error'] ?? "Verification is still {$currentStatus}. Complete it in WhatsApp or enter your OTP code.";
                }
            }
        } elseif ($action === 'resend_otp') {
            $requestId = (string) ($_SESSION['wacm_request_id'] ?? '');
            if ($requestId !== '') {
                $resendRes = wacm_resend($requestId);
                if (!empty($resendRes['success'])) {
                    $message = 'A fresh OTP has been resent.';
                } else {
                    $error = $resendRes['message'] ?? $resendRes['error'] ?? 'Resend request failed or cooldown active.';
                }
            }
        }
    }
}

$isLoggedIn = !empty($_SESSION['user_authenticated']);
$isAwaitingOtp = !$isLoggedIn && !empty($_SESSION['wacm_request_id']);
$csrf = htmlspecialchars((string) $_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WACM Verification - Core PHP Login Form Demo</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen flex items-center justify-center p-4">
    <div class="max-w-md w-full bg-slate-800 border border-slate-700 rounded-2xl shadow-2xl p-6 sm:p-8">
        <div class="text-center mb-6">
            <h1 class="text-2xl font-bold tracking-tight text-white">Secure Login Demo</h1>
            <p class="text-xs text-slate-400 mt-1">Core PHP + WACM Verification Hub</p>
        </div>

        <?php if ($error): ?>
            <div class="mb-5 bg-rose-500/15 border border-rose-500/40 text-rose-300 text-sm p-3.5 rounded-xl">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="mb-5 bg-emerald-500/15 border border-emerald-500/40 text-emerald-300 text-sm p-3.5 rounded-xl">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <div class="text-center py-4">
                <h2 class="text-xl font-semibold text-white">Welcome Back!</h2>
                <div class="mt-3 inline-block bg-slate-700/50 border border-slate-600 px-4 py-2 rounded-lg text-emerald-300 font-mono text-base font-semibold">
                    <?= htmlspecialchars((string) $_SESSION['user_identifier'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <form method="POST" action="03_login_form_demo.php" class="mt-6">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="w-full inline-flex justify-center py-2.5 px-4 rounded-xl text-sm font-medium bg-rose-600 hover:bg-rose-500 text-white transition">
                        Sign Out
                    </button>
                </form>
            </div>

        <?php elseif ($isAwaitingOtp): ?>
            <div class="bg-slate-700/40 border border-slate-700 p-3 rounded-xl mb-5 flex items-center justify-between">
                <div>
                    <span class="text-xs text-slate-400 block">Sent OTP to</span>
                    <span class="text-sm font-semibold text-emerald-400 font-mono"><?= htmlspecialchars((string) $_SESSION['wacm_identifier'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <form method="POST" action="03_login_form_demo.php">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="reset">
                    <button type="submit" class="text-xs text-slate-400 hover:text-white underline">Change</button>
                </form>
            </div>

            <?php if (!empty($_SESSION['wacm_wa_url'])): ?>
                <div class="mb-5 p-3.5 bg-emerald-950/40 border border-emerald-600/40 rounded-xl text-center space-y-2.5">
                    <p class="text-xs text-emerald-300 font-medium">⚡ Or complete with 1-Click WhatsApp:</p>
                    <a href="<?= htmlspecialchars((string) $_SESSION['wacm_wa_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold shadow">
                        Open WhatsApp Link
                    </a>
                    <form method="POST" action="03_login_form_demo.php">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="check_status">
                        <button type="submit" class="w-full py-2 px-3 rounded-lg bg-slate-800 hover:bg-slate-700 border border-emerald-600/40 text-emerald-200 text-xs font-semibold transition">
                            I've Verified on WhatsApp &mdash; Check Status
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <form method="POST" action="03_login_form_demo.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="verify_otp">
                <input type="text" name="otp_code" maxlength="10" placeholder="123456" required autofocus
                    class="w-full text-center tracking-widest text-2xl font-mono px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white">
                <button type="submit" class="w-full py-3 px-4 rounded-xl text-sm font-bold bg-emerald-500 hover:bg-emerald-400 text-slate-950 transition">
                    Verify &amp; Sign In
                </button>
            </form>

            <form method="POST" action="03_login_form_demo.php" class="mt-4 text-right">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="resend_otp">
                <button type="submit" class="text-xs text-emerald-400 hover:text-emerald-300 font-medium">Resend OTP</button>
            </form>

        <?php else: ?>
            <form method="POST" action="03_login_form_demo.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="send_otp">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Phone Number or Email</label>
                    <input type="text" name="identifier" placeholder="+919876543210 or user@example.com" required autofocus
                        class="w-full px-4 py-3 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-2">Channel</label>
                    <select name="channel" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-900 border border-slate-700 text-white text-sm">
                        <option value="whatsapp" selected>WhatsApp (OTP &amp; 1-Click)</option>
                        <option value="email">Email OTP</option>
                    </select>
                </div>
                <button type="submit" class="w-full py-3 px-4 rounded-xl text-sm font-bold bg-emerald-500 hover:bg-emerald-400 text-slate-950 transition">
                    Send Verification Code
                </button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
