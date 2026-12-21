<?php
/**
 * WACM Verification Hub - Core PHP Starter Dashboard & Testing Playground
 * 
 * An interactive, visual testing console and documentation portal
 * for developers to test their API keys, try out WhatsApp 1-Click & OTP flows,
 * and view ready-to-copy integration code snippets.
 * 
 * Run locally with built-in PHP web server:
 * php -S 127.0.0.1:8000
 * Then visit: http://127.0.0.1:8000
 */

declare(strict_types=1);

require_once __DIR__ . '/src/helpers.php';
wacm_load_config(__DIR__);

use Wacm\Verification\WacmVerification;

$isDummyKey = WacmVerification::isPlaceholderKey(WACM_PUBLIC_KEY);
$hasSecretKey = !WacmVerification::isPlaceholderSecret(WACM_SECRET_KEY);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WACM Verification Hub &mdash; Core PHP Starter</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        pre, code { font-family: 'JetBrains Mono', monospace; }
    </style>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen">

    <!-- Top Navigation -->
    <header class="border-b border-slate-800 bg-slate-900/60 backdrop-blur-md sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-emerald-600 to-teal-400 flex items-center justify-center shadow-lg shadow-emerald-500/20 text-slate-950 font-black text-lg">
                    W
                </div>
                <div>
                    <span class="font-bold text-white text-base tracking-tight">WACM Verification</span>
                    <span class="ml-2 text-xs px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-medium">Core PHP Starter</span>
                </div>
            </div>

            <div class="flex items-center space-x-3 text-xs">
                <?php if ($isDummyKey): ?>
                    <span class="px-2.5 py-1 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-300 font-medium flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                        Dummy Keys Active
                    </span>
                <?php else: ?>
                    <span class="px-2.5 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 font-medium flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        Keys Configured
                    </span>
                <?php endif; ?>

                <?php if ($hasSecretKey): ?>
                    <span class="px-2.5 py-1 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 font-medium flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        HMAC Signed
                    </span>
                <?php else: ?>
                    <span class="px-2.5 py-1 rounded-lg bg-slate-800 border border-slate-700 text-slate-300 font-medium flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                        Unsigned Mode
                    </span>
                <?php endif; ?>

                <button type="button" onclick="testConnection()" id="btnTestConfig" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 font-medium transition">
                    Test Connection (/config)
                </button>

                <a href="examples/03_login_form_demo.php" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 font-medium transition">
                    View Login Demo &rarr;
                </a>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <?php if ($isDummyKey): ?>
            <!-- Setup Alert Banner -->
            <div class="mb-8 p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-xl bg-amber-500/20 text-amber-300 mt-0.5">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-amber-200">Configure your WACM credentials</h3>
                        <p class="text-xs text-amber-300/80 mt-0.5">
                            Open <code class="bg-amber-950/60 px-1.5 py-0.5 rounded text-amber-200 font-mono">config.php</code> and paste your real <code class="font-mono">WACM_PUBLIC_KEY</code> and <code class="font-mono">WACM_SECRET_KEY</code> from the WACM Portal to send live OTPs.
                        </p>
                    </div>
                </div>
                <button onclick="document.getElementById('config-modal').classList.remove('hidden')" class="text-xs font-semibold px-3 py-2 rounded-xl bg-amber-500 text-slate-950 hover:bg-amber-400 transition whitespace-nowrap">
                    View config.php
                </button>
            </div>
        <?php endif; ?>

        <!-- Hero Section -->
        <div class="mb-8">
            <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight">
                Verification Testing Playground
            </h1>
            <p class="text-slate-400 text-sm mt-1 max-w-3xl">
                Test OTP dispatch, 1-Click WhatsApp verification links, status polling, and resends directly against WACM Verification APIs using Core PHP.
            </p>
        </div>

        <!-- Grid Layout: Playground + Live Inspector -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
            
            <!-- Left 7 cols: Interactive Testing Console -->
            <div class="lg:col-span-7 space-y-6">
                
                <!-- STEP 1: Dispatch Request Card -->
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 text-xs font-bold flex items-center justify-center">1</span>
                            <h2 class="text-base font-semibold text-white">Create Verification Request</h2>
                        </div>
                        <span class="text-xs font-mono text-slate-500">POST /api/request.php</span>
                    </div>

                    <form id="requestForm" class="space-y-4" onsubmit="event.preventDefault(); dispatchRequest();">
                        <div id="cachedVerifiedBanner" class="hidden p-3.5 rounded-xl bg-emerald-950/40 border border-emerald-600/40 text-emerald-300 text-xs">
                            <span class="font-semibold">Already verified via WACM cache.</span> No new OTP was required for this identifier and purpose.
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">
                                Phone Number or Email <span class="text-rose-400">*</span>
                            </label>
                            <input type="text" id="reqPhone" placeholder="+919876543210 or user@example.com" required oninput="syncChannelForIdentifier()"
                                class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-transparent text-sm font-mono">
                            <p class="text-xs text-slate-500 mt-1">Include country code for phone (e.g., +91 for India, +1 for USA).</p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">
                                    Channel
                                </label>
                                <select id="reqChannel" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                    <option value="whatsapp" selected>WhatsApp (OTP &amp; 1-Click)</option>
                                    <option value="email">Email OTP</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">
                                    Purpose
                                </label>
                                <input type="text" id="reqPurpose" value="login"
                                    class="w-full px-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 font-mono">
                            </div>
                        </div>

                        <button type="submit" id="btnRequest" class="w-full py-2.5 px-4 rounded-xl text-sm font-bold bg-emerald-500 hover:bg-emerald-400 text-slate-950 transition flex items-center justify-center gap-2 shadow-lg shadow-emerald-500/20">
                            <span>Send Verification Request</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                            </svg>
                        </button>
                    </form>
                </div>

                <!-- STEP 2: Validate OTP & WhatsApp 1-Click Card (Conditional / Reactive) -->
                <div id="verifyCard" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl opacity-60 pointer-events-none transition-all">
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-6 h-6 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 text-xs font-bold flex items-center justify-center">2</span>
                            <h2 class="text-base font-semibold text-white">Verify Code or 1-Click WhatsApp</h2>
                        </div>
                        <span class="text-xs font-mono text-slate-500">POST /api/verify.php</span>
                    </div>

                    <!-- Active Request Info Banner -->
                    <div class="bg-slate-950 border border-slate-800 p-3 rounded-xl mb-4 text-xs font-mono flex items-center justify-between">
                        <div>
                            <span class="text-slate-500">Request ID:</span>
                            <span id="activeRequestId" class="text-emerald-400 font-bold ml-1">None</span>
                        </div>
                        <div id="pollBadge" class="hidden items-center gap-1 text-slate-400 text-xs font-sans">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                            Polling...
                        </div>
                    </div>

                    <!-- WhatsApp 1-Click Link Box (If Available) -->
                    <div id="waOneClickBox" class="hidden mb-4 p-4 rounded-xl bg-emerald-950/40 border border-emerald-600/40 text-center">
                        <p class="text-xs text-emerald-300 font-semibold mb-2">⚡ 1-Click WhatsApp Verification Ready</p>
                        <a id="waOneClickLink" href="#" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-md transition">
                            <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.007c.106.005.249-.04.39.298.144.347.491 1.2.534 1.288.043.088.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.861.174.086.275.072.376-.044.101-.116.433-.506.549-.68.116-.173.231-.145.39-.086s1.011.477 1.184.564.289.13.332.203c.044.072.044.419-.1.824z"/></svg>
                            Open WhatsApp to Verify Instantly
                        </a>
                        <p class="text-[11px] text-emerald-400/80 mt-2">Clicking will auto-fill your verification text. Polling is active!</p>
                    </div>

                    <!-- OTP Code Form -->
                    <form id="verifyForm" class="space-y-4" onsubmit="event.preventDefault(); submitVerify();">
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">
                                Enter OTP Code
                            </label>
                            <input type="text" id="otpCode" maxlength="12" placeholder="123456"
                                class="w-full text-center tracking-widest text-2xl font-mono px-4 py-2.5 rounded-xl bg-slate-950 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        </div>

                        <div class="flex items-center gap-3">
                            <button type="submit" id="btnVerify" class="flex-1 py-2.5 px-4 rounded-xl text-sm font-bold bg-emerald-500 hover:bg-emerald-400 text-slate-950 transition">
                                Verify Code
                            </button>
                            <button type="button" onclick="triggerResend()" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 transition">
                                Resend OTP
                            </button>
                            <button type="button" onclick="checkStatusManual()" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 transition">
                                Check Status
                            </button>
                        </div>
                    </form>
                </div>

            </div>

            <!-- Right 5 cols: Live JSON Network Inspector -->
            <div class="lg:col-span-5">
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 shadow-xl sticky top-24">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-800 mb-3">
                        <div class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-300">Live API Inspector</span>
                        </div>
                        <span id="httpStatusBadge" class="text-[11px] px-2 py-0.5 rounded font-mono bg-slate-800 text-slate-400">Idle</span>
                    </div>

                    <div class="text-[11px] text-slate-400 mb-2 font-mono flex items-center justify-between">
                        <span>Last Endpoint: <span id="lastEndpoint" class="text-slate-200 font-semibold">-</span></span>
                        <button onclick="clearInspector()" class="text-slate-500 hover:text-slate-300">Clear</button>
                    </div>

                    <div class="relative">
                        <pre id="jsonOutput" class="w-full bg-slate-950 border border-slate-800/80 rounded-xl p-3.5 text-xs text-emerald-400 font-mono overflow-x-auto max-h-[460px] leading-relaxed select-all">// Responses and live network payloads will appear here.
// Click "Send Verification Request" to begin.</pre>
                    </div>
                </div>
            </div>

        </div>

        <!-- Documentation & Copy-Paste Integration Tabs -->
        <div class="mt-12 pt-8 border-t border-slate-800">
            <h2 class="text-xl font-bold text-white mb-2">Ready-to-Use Core PHP Integration Snippets</h2>
            <p class="text-slate-400 text-xs mb-6">Easily copy these snippets into your existing procedural, MVC, or modern PHP projects.</p>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
                <!-- Tab Headers -->
                <div class="flex border-b border-slate-800 bg-slate-950/60 overflow-x-auto text-xs font-medium">
                    <button onclick="switchTab('tab-procedural')" id="btn-tab-procedural" class="px-5 py-3 border-b-2 border-emerald-500 text-white font-semibold flex items-center gap-2">
                        <span>1. Procedural (3 Lines)</span>
                    </button>
                    <button onclick="switchTab('tab-oop')" id="btn-tab-oop" class="px-5 py-3 border-b-2 border-transparent text-slate-400 hover:text-slate-200 flex items-center gap-2">
                        <span>2. OOP Client SDK</span>
                    </button>
                    <button onclick="switchTab('tab-ajax')" id="btn-tab-ajax" class="px-5 py-3 border-b-2 border-transparent text-slate-400 hover:text-slate-200 flex items-center gap-2">
                        <span>3. AJAX Proxy API</span>
                    </button>
                    <button onclick="switchTab('tab-webhook')" id="btn-tab-webhook" class="px-5 py-3 border-b-2 border-transparent text-slate-400 hover:text-slate-200 flex items-center gap-2">
                        <span>4. Webhook Receiver</span>
                    </button>
                </div>

                <!-- Tab 1: Procedural -->
                <div id="tab-procedural" class="p-6">
                    <p class="text-xs text-slate-300 mb-3">Include <code class="text-emerald-400 font-mono">src/helpers.php</code> in any legacy or procedural script:</p>
                    <pre class="bg-slate-950 border border-slate-800 rounded-xl p-4 text-xs text-slate-200 overflow-x-auto leading-relaxed"><code>&lt;?php
require_once __DIR__ . '/src/helpers.php';
wacm_load_config(__DIR__);

// 1. Dispatch Verification Request
$res = wacm_request('+919876543210', ['channel' => 'whatsapp', 'purpose' => 'login']);
if (wacm_is_cached_verification($res)) {
    session_regenerate_id(true);
    $_SESSION['user_phone'] = '+919876543210';
    exit;
}

$requestId = $res['request_id'] ?? null;
$oneClickUrl = wacm_extract_one_click_url($res);

// 2. Validate user OTP entered on HTML form
$verify = wacm_verify($requestId, $_POST['otp_code']);
if (!empty($verify['verified'])) {
    session_regenerate_id(true);
    $_SESSION['user_phone'] = '+919876543210';
}
?&gt;</code></pre>
                </div>

                <!-- Tab 2: OOP -->
                <div id="tab-oop" class="p-6 hidden">
                    <p class="text-xs text-slate-300 mb-3">Use <code class="text-emerald-400 font-mono">WacmVerification</code> class with custom constructor credentials:</p>
                    <pre class="bg-slate-950 border border-slate-800 rounded-xl p-4 text-xs text-slate-200 overflow-x-auto leading-relaxed"><code>&lt;?php
require_once __DIR__ . '/src/WacmVerification.php';

use Wacm\Verification\WacmVerification;

$wacm = new WacmVerification([
    'public_key' => 'vpub_...',
    'secret_key' => 'vsec_...', // Generates HMAC X-Signature header
]);

// 1. Request OTP
$request = $wacm->request('+919876543210', ['channel' => 'whatsapp']);
$requestId = $request['request_id'];
$waUrl = WacmVerification::extractOneClickUrl($request);

// 2. Check Status / Poll (Useful for 1-Click WhatsApp)
$status = $wacm->status($requestId);

// 3. Verify
$result = $wacm->verify($requestId, '123456');
?&gt;</code></pre>
                </div>

                <!-- Tab 3: AJAX -->
                <div id="tab-ajax" class="p-6 hidden">
                    <p class="text-xs text-slate-300 mb-3">Call the pre-built JSON endpoints in <code class="text-emerald-400 font-mono">api/</code> from your frontend JavaScript:</p>
                    <pre class="bg-slate-950 border border-slate-800 rounded-xl p-4 text-xs text-slate-200 overflow-x-auto leading-relaxed"><code>// JavaScript frontend (Fetch / Axios / jQuery)
async function requestOtp(phone) {
  const res = await fetch('/api/request.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ identifier: phone, channel: 'whatsapp' })
  });
  const data = await res.json();
  console.log('Request ID:', data.request_id);
}

async function verifyOtp(requestId, code) {
  const res = await fetch('/api/verify.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ request_id: requestId, code: code })
  });
  const data = await res.json();
  if (data.verified) alert('Phone Verified Successfully!');
}</code></pre>
                </div>

                <!-- Tab 4: Webhook -->
                <div id="tab-webhook" class="p-6 hidden">
                    <p class="text-xs text-slate-300 mb-3">Handle asynchronous status notifications securely with HMAC verification in <code class="text-emerald-400 font-mono">api/webhook.php</code>:</p>
                    <pre class="bg-slate-950 border border-slate-800 rounded-xl p-4 text-xs text-slate-200 overflow-x-auto leading-relaxed"><code>&lt;?php
require_once __DIR__ . '/src/helpers.php';
wacm_load_config(__DIR__);

use Wacm\Verification\WacmVerification;

$rawBody = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_X_SIGNATURE'] ?? $_SERVER['HTTP_X_WACM_SIGNATURE'] ?? '';

// Uses WACM_WEBHOOK_SECRET, falling back to WACM_SECRET_KEY
$wacm = new WacmVerification();
if (!$wacm->verifyWebhookSignature($rawBody, $signature)) {
    http_response_code(401);
    die(json_encode(['error' => 'Invalid signature']));
}

$event = json_decode($rawBody, true);
if (!is_array($event)) {
    http_response_code(400);
    die(json_encode(['error' => 'Invalid JSON payload']));
}

if (($event['event'] ?? '') === 'verification.successful') {
    $identifier = $event['data']['identifier'] ?? null;
    // updateUserStatus($identifier, 'verified');
}
http_response_code(200);
echo json_encode(['received' => true]);
?&gt;</code></pre>
                </div>

            </div>
        </div>

    </main>

    <!-- Config Modal -->
    <div id="config-modal" class="hidden fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-slate-900 border border-slate-700 max-w-lg w-full rounded-2xl p-6 shadow-2xl">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-white">How to configure your API Keys</h3>
                <button onclick="document.getElementById('config-modal').classList.add('hidden')" class="text-slate-400 hover:text-white">✕</button>
            </div>
            <p class="text-xs text-slate-300 mb-3">
                Open <code class="bg-slate-950 px-1.5 py-0.5 rounded text-emerald-400 font-mono">config.php</code> and set:
            </p>
            <pre class="bg-slate-950 p-3.5 rounded-xl text-xs text-emerald-300 font-mono mb-4 overflow-x-auto">
define('WACM_PUBLIC_KEY', 'vpub_your_actual_key');
define('WACM_SECRET_KEY', 'vsec_your_actual_key');
            </pre>
            <p class="text-xs text-slate-400">
                Or set server/shell environment variables (no <code class="font-mono">.env</code> parser is included): e.g. <code class="text-slate-200">export WACM_PUBLIC_KEY=...</code>, Apache <code class="text-slate-200">SetEnv</code>, or Nginx <code class="text-slate-200">fastcgi_param</code> for <code class="text-slate-200">WACM_PUBLIC_KEY</code> &amp; <code class="text-slate-200">WACM_SECRET_KEY</code>.
            </p>
            <div class="mt-5 text-right">
                <button onclick="document.getElementById('config-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-700 text-white">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- Frontend Interactive Script -->
    <script>
        let currentRequestId = null;
        let pollInterval = null;
        let pollStartedAt = 0;
        const POLL_INTERVAL_MS = 2500;
        const POLL_TIMEOUT_MS = 120000;
        const TERMINAL_STATUSES = ['verified', 'expired', 'failed', 'blocked'];

        function syncChannelForIdentifier() {
            const val = document.getElementById('reqPhone').value.trim();
            if (val.includes('@')) {
                document.getElementById('reqChannel').value = 'email';
            }
        }

        async function testConnection() {
            const btn = document.getElementById('btnTestConfig');
            btn.disabled = true;
            btn.textContent = 'Testing...';
            try {
                const response = await fetch('api/config.php');
                const data = await response.json();
                setInspector('GET /api/config.php', response.status, data);
            } catch (err) {
                setInspector('GET /api/config.php', 'Network Error', { error: err.message });
            } finally {
                btn.disabled = false;
                btn.textContent = 'Test Connection (/config)';
            }
        }

        function setInspector(endpoint, status, data) {
            document.getElementById('lastEndpoint').textContent = endpoint;
            const badge = document.getElementById('httpStatusBadge');
            badge.textContent = status;
            if (status.toString().startsWith('2')) {
                badge.className = 'text-[11px] px-2 py-0.5 rounded font-mono bg-emerald-500/20 text-emerald-300 border border-emerald-500/30';
            } else {
                badge.className = 'text-[11px] px-2 py-0.5 rounded font-mono bg-rose-500/20 text-rose-300 border border-rose-500/30';
            }
            document.getElementById('jsonOutput').textContent = JSON.stringify(data, null, 2);
        }

        function clearInspector() {
            document.getElementById('lastEndpoint').textContent = '-';
            document.getElementById('httpStatusBadge').textContent = 'Idle';
            document.getElementById('httpStatusBadge').className = 'text-[11px] px-2 py-0.5 rounded font-mono bg-slate-800 text-slate-400';
            document.getElementById('jsonOutput').textContent = '// Cleared.';
        }

        async function dispatchRequest() {
            syncChannelForIdentifier();
            const phone = document.getElementById('reqPhone').value.trim();
            const channel = document.getElementById('reqChannel').value;
            const purpose = document.getElementById('reqPurpose').value.trim();
            const btn = document.getElementById('btnRequest');
            const cachedBanner = document.getElementById('cachedVerifiedBanner');
            cachedBanner.classList.add('hidden');
            stopPolling();

            btn.disabled = true;
            btn.innerHTML = '<span>Dispatching...</span>';

            try {
                const response = await fetch('api/request.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        identifier: phone,
                        channel: channel,
                        purpose: purpose,
                    })
                });

                const data = await response.json();
                setInspector('POST /api/request.php', response.status, data);

                if (response.ok && data.cached && data.verified) {
                    currentRequestId = null;
                    document.getElementById('activeRequestId').textContent = 'Cached (Verified)';
                    document.getElementById('verifyCard').classList.add('opacity-60', 'pointer-events-none');
                    document.getElementById('waOneClickBox').classList.add('hidden');
                    cachedBanner.classList.remove('hidden');
                    return;
                }

                const resolvedRequestId = data.request_id || data.data?.request_id;
                if (response.ok && resolvedRequestId) {
                    currentRequestId = resolvedRequestId;
                    document.getElementById('activeRequestId').textContent = currentRequestId;
                    
                    // Unlock step 2
                    const verifyCard = document.getElementById('verifyCard');
                    verifyCard.classList.remove('opacity-60', 'pointer-events-none');

                    // Check for WhatsApp 1-click URL
                    const waUrl = data.mobile_actions?.one_click_whatsapp?.universal_url || data.whatsapp_url;
                    if (waUrl) {
                        document.getElementById('waOneClickBox').classList.remove('hidden');
                        document.getElementById('waOneClickLink').href = waUrl;
                        startPolling();
                    } else {
                        document.getElementById('waOneClickBox').classList.add('hidden');
                    }
                } else {
                    alert('Error: ' + (data.error || data.message || 'Request failed.'));
                }
            } catch (err) {
                setInspector('POST /api/request.php', 'Network Error', { error: err.message });
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<span>Send Verification Request</span><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>';
            }
        }

        async function submitVerify() {
            if (!currentRequestId) return alert('No active request ID.');
            const code = document.getElementById('otpCode').value.trim();
            if (!code) return alert('Please enter the OTP code.');

            const btn = document.getElementById('btnVerify');
            btn.disabled = true;
            btn.textContent = 'Verifying...';

            try {
                const response = await fetch('api/verify.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        request_id: currentRequestId,
                        code: code,
                    })
                });

                const data = await response.json();
                setInspector('POST /api/verify.php', response.status, data);

                if (response.ok && (data.verified || data.data?.verified)) {
                    stopPolling();
                    alert('🎉 VERIFIED SUCCESSFULLY!\nTrust Key: ' + (data.trust_key || data.data?.trust_key || 'Granted'));
                } else {
                    alert('Verification Failed: ' + (data.message || data.error || 'Code mismatch.'));
                }
            } catch (err) {
                setInspector('POST /api/verify.php', 'Network Error', { error: err.message });
            } finally {
                btn.disabled = false;
                btn.textContent = 'Verify Code';
            }
        }

        async function checkStatusManual() {
            if (!currentRequestId) return alert('No active request ID.');
            try {
                const response = await fetch(`api/status.php?request_id=${encodeURIComponent(currentRequestId)}`);
                const data = await response.json();
                setInspector(`GET /api/status.php`, response.status, data);

                if (data.is_verified || data.data?.is_verified) {
                    stopPolling();
                    alert('🎉 VERIFIED via WhatsApp 1-Click!');
                }
            } catch (err) {
                setInspector('GET /api/status.php', 'Network Error', { error: err.message });
            }
        }

        async function triggerResend() {
            if (!currentRequestId) return alert('No active request ID.');
            try {
                const response = await fetch('api/resend.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ request_id: currentRequestId })
                });
                const data = await response.json();
                setInspector('POST /api/resend.php', response.status, data);
                if (data.success) {
                    alert('OTP has been resent!');
                } else {
                    alert('Notice: ' + (data.message || data.error || 'Cooldown active'));
                }
            } catch (err) {
                setInspector('POST /api/resend.php', 'Network Error', { error: err.message });
            }
        }

        function startPolling() {
            stopPolling();
            pollStartedAt = Date.now();
            document.getElementById('pollBadge').classList.remove('hidden');
            document.getElementById('pollBadge').classList.add('flex');

            pollInterval = setInterval(async () => {
                if (!currentRequestId) return stopPolling();
                if (Date.now() - pollStartedAt >= POLL_TIMEOUT_MS) {
                    stopPolling();
                    setInspector('GET /api/status.php (Polling Timeout)', 408, { error: 'Polling timed out after 120s.' });
                    return;
                }
                try {
                    const response = await fetch(`api/status.php?request_id=${encodeURIComponent(currentRequestId)}`);
                    const data = await response.json();
                    if (response.status >= 400 && response.status < 500) {
                        stopPolling();
                        setInspector('GET /api/status.php (Polling Stopped)', response.status, data);
                        return;
                    }
                    const statusVal = String(data.status || data.data?.status || '').toLowerCase();
                    if (data.is_verified || data.data?.is_verified) {
                        stopPolling();
                        setInspector('GET /api/status.php (Polling Success)', response.status, data);
                        alert('🎉 User verified via WhatsApp 1-Click!');
                    } else if (TERMINAL_STATUSES.includes(statusVal)) {
                        stopPolling();
                        setInspector(`GET /api/status.php (${statusVal})`, response.status, data);
                    }
                } catch (e) {
                    console.error('Polling error:', e);
                }
            }, POLL_INTERVAL_MS);
        }

        function stopPolling() {
            if (pollInterval) {
                clearInterval(pollInterval);
                pollInterval = null;
            }
            document.getElementById('pollBadge').classList.add('hidden');
            document.getElementById('pollBadge').classList.remove('flex');
        }

        function switchTab(tabId) {
            ['tab-procedural', 'tab-oop', 'tab-ajax', 'tab-webhook'].forEach(id => {
                document.getElementById(id).classList.add('hidden');
                document.getElementById('btn-' + id).className = 'px-5 py-3 border-b-2 border-transparent text-slate-400 hover:text-slate-200 flex items-center gap-2';
            });
            document.getElementById(tabId).classList.remove('hidden');
            document.getElementById('btn-' + tabId).className = 'px-5 py-3 border-b-2 border-emerald-500 text-white font-semibold flex items-center gap-2';
        }
    </script>

</body>
</html>
