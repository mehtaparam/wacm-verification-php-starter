# WACM Verification Hub — Core PHP Starter

> Official zero-dependency **Core PHP** starter kit and client SDK for **WACM Verification Hub** (WhatsApp OTP, 1-Click WhatsApp Verification, and Email OTP).

---

## Table of Contents

1. [Highlights](#highlights)
2. [How It Works](#how-it-works)
3. [Choose Your Integration Path](#choose-your-integration-path)
4. [Prerequisites](#prerequisites)
5. [Quickstart (3 Minutes)](#quickstart-3-minutes)
6. [Project Structure](#project-structure)
7. [Configuration Reference](#configuration-reference)
8. [Managing Environments, Profiles & Keys](#managing-environments-profiles--keys)
9. [SDK Usage & Reference](#sdk-usage--reference)
10. [Pre-Built JSON Proxy Endpoints (`api/*.php`)](#pre-built-json-proxy-endpoints-apiphp)
11. [Webhooks Guide](#webhooks-guide)
12. [Runnable Examples & CLI Tool](#runnable-examples--cli-tool)
13. [Testing & CI](#testing--ci)
14. [Security & Production Checklist](#security--production-checklist)
15. [Troubleshooting](#troubleshooting)
16. [Links & License](#links--license)

---

## Highlights

- **Zero external dependencies**: Works on **PHP 7.4 through PHP 8.4+** with standard `curl` and `json` extensions. No Composer required.
- **Dual programming styles**:
  - **Procedural helpers** (`src/helpers.php`): `wacm_config()`, `wacm_request()`, `wacm_verify()`, `wacm_status()`, `wacm_resend()`, `wacm_verify_webhook()`, `wacm_extract_one_click_url()`, `wacm_is_cached_verification()`.
  - **Object-oriented SDK** (`src/WacmVerification.php`): namespaced `Wacm\Verification\WacmVerification` class with runtime config injection.
- **Contract-accurate & secure**:
  - Outgoing **HMAC-SHA256** signing (`X-Timestamp`, `X-Signature`) over `timestamp.METHOD.path.body` (no leading slash, matching Laravel `$request->path()`).
  - Timing-safe incoming webhook verification (`hash_equals`) that **fails closed** with HTTP `500` if no webhook/API secret is configured.
  - Allowlist-based CORS (`WACM_ALLOWED_ORIGINS`) on `api/*.php` proxies and zero CORS headers on `api/webhook.php` / `examples/05_webhook_handler.php`.
  - Validated client IP forwarding (`FILTER_VALIDATE_IP`) and redacted debug logging (never logs raw OTP codes or signatures).
  - `session_regenerate_id(true)` on login/verify (avoiding duplicate rotations on repeated polls) and CSRF-protected forms in `examples/03_login_form_demo.php`.
- **Interactive playground, 5 runnable examples, CLI tool, and unit + live HTTP integration tests** included.

---

## How It Works

```text
Your Frontend (Browser/App)         Your PHP Backend              WACM Verification Hub
───────────────────────────         ────────────────              ─────────────────────
1. Submit phone or email   ───────► POST /api/request.php ──────► POST /request (HMAC signed)
                                                                      │
                                    ◄── { request_id,                 ├─ Sends WhatsApp/Email OTP
                                          mobile_actions }  ◄─────────┤  (or returns cached: true)
                                                                      │
2a. [OTP flow] Enter code  ───────► POST /api/verify.php  ──────► POST /verify
                                    ◄── { verified: true,             │
                                          trust_key }       ◄─────────┘
2b. [1-Click WhatsApp] Tap link ─────────────────────────────────► User sends prefilled message
    Poll status every 2s   ───────► GET  /api/status.php  ──────► GET  /status/{request_id}
                                    ◄── { is_verified: true } ◄───────┘

3. [Optional async] Webhook ◄─────  POST /api/webhook.php ◄─────── Signed HMAC-SHA256 event
```

- **Cached verification:** If the same identifier + purpose was recently verified inside the profile's cache window, `/request` returns `{"success": true, "cached": true, "verified": true}` with **no** `request_id`. Skip OTP entry and sign the user in.
- **OTP reuse:** If a pending OTP already exists, `/request` extends its expiry, resends it, and returns `"reused": true` alongside the existing `request_id`.

---

## Choose Your Integration Path

Pick the path that matches your app — you don't need every file in this repo:

| Path | Best For | Copy These Files |
| --- | --- | --- |
| **1. Procedural / Classic PHP** | Core PHP apps, WordPress, custom scripts | `src/WacmVerification.php`, `src/helpers.php`, `config.example.php` → `config.php` |
| **2. Object-Oriented (OOP)** | Laravel, Symfony, CodeIgniter, Slim, custom MVC | `src/WacmVerification.php` (pass config array or use env vars) |
| **3. Frontend / SPA + JSON Proxies** | React, Vue, Alpine, vanilla JS calling PHP | `src/*`, `config.php`, and `api/*.php` |
| **4. Async Webhooks** | Marking orders/users verified server-to-server | `src/*`, `config.php`, and `api/webhook.php` (or `examples/05_webhook_handler.php`) |

### Copy-Paste SPA / Vanilla JS Snippet (Path 3)

```html
<script>
async function sendOtp(identifier) {
  const res = await fetch('/api/request.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ identifier, purpose: 'login' }),
  });
  const data = await res.json();

  // Handle cached verification (no OTP needed)
  if (data.cached && data.verified) {
    return { alreadyVerified: true };
  }
  if (!res.ok || !data.request_id) {
    throw new Error(data.error || 'Failed to send OTP');
  }

  return {
    requestId: data.request_id,
    oneClickUrl: data.mobile_actions?.one_click_whatsapp?.universal_url || null,
  };
}

async function verifyOtp(requestId, code) {
  const res = await fetch('/api/verify.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ request_id: requestId, code }),
  });
  const data = await res.json();
  if (!res.ok || !data.verified) {
    throw new Error(data.error || data.message || 'Invalid code');
  }
  return data; // { verified: true, trust_key, session_authenticated: true }
}

async function resendOtp(requestId) {
  const res = await fetch('/api/resend.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ request_id: requestId }),
  });
  return res.json();
}

function pollStatus(requestId, onVerified, intervalMs = 2000, timeoutMs = 120000) {
  const started = Date.now();
  const terminal = new Set(['verified', 'expired', 'failed', 'blocked']);
  const timer = setInterval(async () => {
    if (Date.now() - started >= timeoutMs) return clearInterval(timer);
    const res = await fetch(`/api/status.php?request_id=${encodeURIComponent(requestId)}`);
    if (res.status >= 400 && res.status < 500) return clearInterval(timer);
    const data = await res.json();
    if (data.is_verified) {
      clearInterval(timer);
      onVerified(data);
    } else if (terminal.has(String(data.status || '').toLowerCase())) {
      clearInterval(timer);
    }
  }, intervalMs);
  return () => clearInterval(timer);
}
</script>
```

---

## Prerequisites

- **PHP 7.4 – 8.4+**
- Standard extensions: **`curl`** and **`json`**

Verify your environment in one command:

```bash
php -v && php -r "echo extension_loaded('curl') && extension_loaded('json') ? 'OK' : 'MISSING', PHP_EOL;"
```

---

## Quickstart (3 Minutes)

### Step 1: Clone and create `config.php`

```bash
git clone https://github.com/mehtaparam/wacm-verification-php-starter.git
cd wacm-verification-php-starter
cp config.example.php config.php
```

### Step 2: Add your API keys

Sign in to **WACM Dashboard → Verification → API Keys** (`https://app.wacm.in/verification`) and update `config.php` (already listed in `.gitignore`):

```php
defined('WACM_BASE_URL') || define('WACM_BASE_URL', getenv('WACM_BASE_URL') ?: 'https://app.wacm.in/api/v1/verification');
defined('WACM_PUBLIC_KEY') || define('WACM_PUBLIC_KEY', getenv('WACM_PUBLIC_KEY') ?: 'vpub_your_public_key_here');
defined('WACM_SECRET_KEY') || define('WACM_SECRET_KEY', getenv('WACM_SECRET_KEY') ?: 'vsec_your_secret_key_here');
```

### Step 3: Verify connection & send your first OTP

```bash
# 1. Confirm keys, HMAC signature, and active profile (exits 0 on success, 1 on failure)
php test_cli.php --config-only

# 2. Run the interactive CLI verification flow
php test_cli.php --phone=+919876543210

# 3. Launch the browser playground at http://127.0.0.1:8000
php -S 127.0.0.1:8000

# 4. Run unit & local HTTP integration tests
php tests/sdk_test.php
```

---

## Project Structure

```text
wacm-verification-php-starter/
├── .github/workflows/ci.yml        # GitHub Actions matrix lint & tests (PHP 7.4–8.4)
├── .gitignore                      # Ignores config.php, config.local.php, logs, IDE files
├── LICENSE                         # MIT License
├── README.md                       # This guide
├── config.example.php              # Safe configuration template (copy to config.php)
├── index.php                       # Interactive testing playground & live JSON inspector
├── test_cli.php                    # Terminal test tool (--config-only, --phone, --email)
├── src/
│   ├── WacmVerification.php        # Standalone zero-dependency OOP SDK class
│   └── helpers.php                 # Procedural wrapper functions & config/CORS helpers
├── api/
│   ├── config.php                  # GET proxy -> /config
│   ├── request.php                 # POST proxy -> /request
│   ├── verify.php                  # POST proxy -> /verify (sets PHP session on success)
│   ├── status.php                  # GET proxy -> /status/{request_id} (sets PHP session)
│   ├── resend.php                  # POST proxy -> /resend
│   └── webhook.php                 # Signed POST webhook receiver (no CORS, fails closed)
├── examples/
│   ├── 01_simple_procedural.php    # Minimal procedural CLI script (accepts CLI args)
│   ├── 02_oop_usage.php            # Full OOP SDK lifecycle demo (accepts CLI args)
│   ├── 03_login_form_demo.php      # 2-step HTML login with CSRF, OTP, and 1-Click WhatsApp
│   ├── 04_ajax_backend.php         # Single-file JSON action controller (POST for mutations)
│   └── 05_webhook_handler.php      # Annotated fail-closed webhook handler with PDO pattern
└── tests/
    └── sdk_test.php                # Zero-dependency unit + local HTTP integration tests
```

---

## Configuration Reference

Every option can be defined as a PHP constant in `config.php` or supplied via server/shell environment variables.

> **Note:** No `.env` file parser is bundled. Set environment variables via your shell (`export`), Apache (`SetEnv`), Nginx/PHP-FPM (`fastcgi_param`), Docker, or hosting control panel — or edit `config.php`.

| Constant / Env Var | Required | Default | Description |
| --- | --- | --- | --- |
| `WACM_BASE_URL` | No | `https://app.wacm.in/api/v1/verification` | Base URL for WACM Verification API (`http://` or `https://`). |
| `WACM_PUBLIC_KEY` | **Yes** | `vpub_your_public_key_here` | Public API key (`vpub_...`) sent in `X-Public-Key`. |
| `WACM_SECRET_KEY` | Recommended | `vsec_your_secret_key_here` | Backend-only secret (`vsec_...`). Enables HMAC-SHA256 request signing and acts as fallback webhook secret. |
| `WACM_PROFILE_ID` | No | `""` | Optional Verification Profile UUID. Defaults to the key's bound or company default profile. |
| `WACM_DEFAULT_CHANNEL` | No | `whatsapp` | Default channel for phone identifiers (`whatsapp` or `email`). Email addresses always auto-select `email`. |
| `WACM_DEFAULT_PURPOSE` | No | `login` | Default purpose tag (`login`, `signup`, `checkout`, etc.). |
| `WACM_WEBHOOK_SECRET` | No | `""` | Optional dedicated webhook signing secret. Takes precedence over `WACM_SECRET_KEY`. |
| `WACM_ALLOWED_ORIGINS` | No | `""` | Comma-separated CORS allowlist for `api/*.php` proxies (e.g. `https://app.example.com,http://localhost:5173`). Empty = same-origin only. |
| `WACM_TIMEOUT` | No | `15` | HTTP request timeout in seconds (minimum `1`). |
| `WACM_DEBUG` | No | `false` | Enables redacted request/error logging via `error_log` and detailed `500` error messages. **Keep `false` in production.** |

---

## Managing Environments, Profiles & Keys

### Local vs Staging vs Production

- **Local development:** Copy `config.example.php` → `config.php` (gitignored) and test via `php -S 127.0.0.1:8000` or `php test_cli.php`.
- **Production / Staging:** Prefer server-level environment variables instead of storing secrets on disk:
  - **Shell / CI / Docker:**
    ```bash
    export WACM_PUBLIC_KEY="vpub_..."
    export WACM_SECRET_KEY="vsec_..."
    export WACM_WEBHOOK_SECRET="whsec_..."
    export WACM_ALLOWED_ORIGINS="https://app.example.com"
    export WACM_DEBUG="false"
    ```
  - **Apache (`.htaccess` or VirtualHost):**
    ```apache
    SetEnv WACM_PUBLIC_KEY "vpub_..."
    SetEnv WACM_SECRET_KEY "vsec_..."
    SetEnv WACM_ALLOWED_ORIGINS "https://app.example.com"
    ```
  - **Nginx + PHP-FPM (`server` / `location ~ \.php$`):**
    ```nginx
    fastcgi_param WACM_PUBLIC_KEY "vpub_...";
    fastcgi_param WACM_SECRET_KEY "vsec_...";
    fastcgi_param WACM_ALLOWED_ORIGINS "https://app.example.com";
    ```

### Block Direct Web Access to `config.php`

Even though `config.php` only defines constants, explicitly deny direct HTTP access in production:

- **Apache (`.htaccess`):**
  ```apache
  <FilesMatch "^(config\.php|config\.example\.php|config\.local\.php)$">
      Require all denied
  </FilesMatch>
  ```
- **Nginx:**
  ```nginx
  location ~* /(config(\.example|\.local)?\.php|\.git|\.env) {
      deny all;
      return 404;
  }
  ```

### Managing Multiple Profiles & Purposes

- **Single profile:** Leave `WACM_PROFILE_ID` empty to use the API key's bound profile (or your company's default active profile), or set `WACM_PROFILE_ID` globally.
- **Multiple profiles in one app:** Override per call with `profile_id` and tag flows with `purpose`:
  ```php
  // Signup flow with stricter profile
  $res = wacm_request($phone, [
      'profile_id' => '86142839-468d-4eae-9014-1f65a8f77fbe',
      'purpose'    => 'signup',
  ]);

  // Checkout confirmation
  $res = wacm_request($phone, [
      'purpose' => 'checkout',
  ]);
  ```

### Rotating Secrets Safely

1. Configure a dedicated `WACM_WEBHOOK_SECRET` in WACM Dashboard and your server (independent from `WACM_SECRET_KEY`).
2. When rotating API keys, create a new key pair in **WACM Dashboard → Verification → API Keys**, deploy the new `WACM_PUBLIC_KEY` / `WACM_SECRET_KEY`, confirm with `php test_cli.php --config-only`, and then revoke the old key.

---

## SDK Usage & Reference

### Procedural vs Object-Oriented

<table>
<tr><th>Procedural (<code>src/helpers.php</code>)</th><th>Object-Oriented (<code>src/WacmVerification.php</code>)</th></tr>
<tr><td>

```php
<?php
require_once __DIR__ . '/src/helpers.php';
wacm_load_config(__DIR__);

$res = wacm_request('+919876543210', [
    'channel' => 'whatsapp',
    'purpose' => 'login',
]);

if (wacm_is_cached_verification($res)) {
    session_regenerate_id(true);
    $_SESSION['verified'] = true;
    exit;
}

$requestId = $res['request_id'] ?? null;
$waUrl = wacm_extract_one_click_url($res);

$verify = wacm_verify($requestId, $_POST['otp_code']);
if (!empty($verify['verified'])) {
    session_regenerate_id(true);
    $_SESSION['verified'] = true;
    $_SESSION['trust_key'] = $verify['trust_key'] ?? null;
}
```

</td><td>

```php
<?php
require_once __DIR__ . '/src/WacmVerification.php';

use Wacm\Verification\WacmVerification;

$wacm = new WacmVerification([
    'public_key'     => 'vpub_...',
    'secret_key'     => 'vsec_...',
    'webhook_secret' => '', // optional
    'timeout'        => 15,
]);

$config = $wacm->getConfig();
$req = $wacm->request('+919876543210', [
    'channel' => 'whatsapp',
    'purpose' => 'login',
]);
$waUrl  = WacmVerification::extractOneClickUrl($req);
$intent = WacmVerification::extractOneClickIntentUrl($req);
$status = $wacm->status($req['request_id']);
$verify = $wacm->verify($req['request_id'], '123456');
$resend = $wacm->resend($req['request_id']);
```

</td></tr>
</table>

### Endpoints & Methods

| Procedural Helper | OOP Method | API Endpoint | Description |
| --- | --- | --- | --- |
| `wacm_config()` | `$wacm->getConfig()` | `GET /config` | Fetch active profile, channels, OTP rules, WhatsApp bot info, and polling guidance. |
| `wacm_request($id, $opts)` | `$wacm->request($id, $opts)` | `POST /request` | Create an OTP / 1-Click WhatsApp verification request. |
| `wacm_verify($requestId, $code)` | `$wacm->verify($requestId, $code)` | `POST /verify` | Validate an OTP code entered by the user. |
| `wacm_status($requestId)` | `$wacm->status($requestId)` | `GET /status/{request_id}` | Poll real-time status (used for 1-Click WhatsApp completion). |
| `wacm_resend($requestId)` | `$wacm->resend($requestId)` | `POST /resend` | Resend an OTP for a pending request. |
| `wacm_verify_webhook($raw, $sig)` | `$wacm->verifyWebhookSignature($raw, $sig)` | Incoming webhook | Timing-safe HMAC-SHA256 verification of raw webhook body. |
| `wacm_format_phone($phone, $cc)` | `WacmVerification::formatPhone($phone, $cc)` | Local helper | Normalize to E.164 (handles 10-digit, leading `0`, and `00` international prefix). |
| `wacm_extract_one_click_url($res)` | `WacmVerification::extractOneClickUrl($res)` | Local helper | Extract `mobile_actions.one_click_whatsapp.universal_url` (`https://wa.me/...`). |
| — | `WacmVerification::extractOneClickIntentUrl($res)` | Local helper | Extract `mobile_actions.one_click_whatsapp.intent_url` (`whatsapp://send?...`). |
| `wacm_is_cached_verification($res)` | `WacmVerification::isCachedVerification($res)` | Local helper | Returns `true` when `cached` and `verified` are both truthy. |

### `request($identifier, $options)` Options

| Option | Type | Description |
| --- | --- | --- |
| `channel` | `string` | `'whatsapp'` or `'email'`. Defaults to `'email'` when `$identifier` contains `@`, else `WACM_DEFAULT_CHANNEL`. |
| `purpose` | `string` | Purpose tag (e.g. `'login'`, `'signup'`, `'checkout'`). Defaults to `WACM_DEFAULT_PURPOSE`. |
| `profile_id` | `string` | Override Verification Profile UUID for this request. |
| `silent` | `bool` | Skip outbound message delivery (useful for silent/custom flows). |
| `trust_key` | `string` | Optional returning-device trust key. |
| `captcha_token` | `string` | Optional CAPTCHA token when enabled on the profile. |
| `ip_address` | `string` | Override forwarded end-user IP (auto-read & validated with `FILTER_VALIDATE_IP`). |
| `user_agent` | `string` | Override forwarded end-user User-Agent. |

### 1-Click WhatsApp & Email OTP Quick Recipes

- **1-Click WhatsApp:** Call `request($phone, ['channel' => 'whatsapp'])`, read `WacmVerification::extractOneClickUrl($res)` (or `extractOneClickIntentUrl($res)` for native mobile deep links), render it as a button, and poll `status($requestId)` until `is_verified` is `true` (or timeout/terminal status).
- **Email OTP:** Pass an email address — the SDK automatically lowercases it and picks `channel: 'email'`:
  ```php
  $res = wacm_request('user@example.com', ['purpose' => 'signup']);
  if (!empty($res['request_id'])) {
      $verify = wacm_verify($res['request_id'], $_POST['otp_code']);
  }
  ```

---

## Pre-Built JSON Proxy Endpoints (`api/*.php`)

These server-side endpoints keep your `WACM_SECRET_KEY` hidden from browsers while allowing AJAX/SPA frontends to interact with WACM.

| Endpoint | Method | Inputs | Response / Session Side Effects |
| --- | --- | --- | --- |
| `/api/config.php` | `GET` | — | Proxies `GET /config`. |
| `/api/request.php` | `POST` | JSON or form: `identifier` (aliases: `recipient`, `phone`), optional `channel`, `purpose`, `silent`, `profile_id`, `trust_key`, `captcha_token` | Proxies `POST /request`. |
| `/api/verify.php` | `POST` | JSON or form: `request_id`, `code` | On `verified: true`, starts session, regenerates ID once per `request_id`, sets `wacm_verified`, `wacm_verified_request_id`, `wacm_trust_key`, `wacm_verified_at`, and adds `session_authenticated: true`. |
| `/api/status.php` | `GET` | Query: `request_id` | On `is_verified: true`, starts session, regenerates ID once per `request_id`, sets `wacm_verified`, `wacm_verified_request_id`, `wacm_trust_key`, `wacm_identifier`, `wacm_verified_at`, and adds `session_authenticated: true`. |
| `/api/resend.php` | `POST` | JSON or form: `request_id` | Proxies `POST /resend`. |
| `/api/webhook.php` | `POST` | Raw JSON body + `X-Signature` (or `X-WACM-Signature`) | Verifies HMAC-SHA256 signature. **No CORS headers.** Fails closed with `500` if no secret is configured. |

All proxy endpoints except `api/webhook.php` emit CORS headers **only** when the request `Origin` matches `WACM_ALLOWED_ORIGINS`.

---

## Webhooks Guide

WACM dispatches asynchronous `POST` events signed with HMAC-SHA256 (Base64) over the **raw JSON body**. See [api/webhook.php](api/webhook.php) (production-ready receiver) and [examples/05_webhook_handler.php](examples/05_webhook_handler.php) (annotated handler with idempotent PDO example).

### Incoming Headers

- `X-Signature` (and alias `X-WACM-Signature`): Base64 HMAC-SHA256 of the raw body using your webhook secret (or API `secret_key` if no dedicated webhook secret is set).
- `X-Webhook-Event`: Event name (`verification.requested`, `verification.successful`, or `verification.failed`).
- `X-Webhook-Timestamp`: Unix timestamp when dispatched.

### Sample Payload

```json
{
  "event": "verification.successful",
  "data": {
    "request_id": "11111111-1111-4111-8111-111111111111",
    "identifier": "+919876543210"
  },
  "timestamp": "2026-12-21T08:15:00+00:00"
}
```

### Fail-Closed Security Note

Both `api/webhook.php` and `examples/05_webhook_handler.php` resolve the signing secret from `WACM_WEBHOOK_SECRET` (preferred) or `WACM_SECRET_KEY`. If neither is configured (or only placeholder values exist), they **return HTTP `500`** and refuse to process the webhook.

### Test Locally with Signed `curl`

```bash
SECRET="vsec_your_real_or_test_secret"
BODY='{"event":"verification.successful","data":{"request_id":"req-123","identifier":"+919876543210"}}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$SECRET" -binary | base64)

curl -i -X POST http://127.0.0.1:8000/api/webhook.php \
  -H "Content-Type: application/json" \
  -H "X-Webhook-Event: verification.successful" \
  -H "X-Signature: $SIG" \
  -d "$BODY"
```

Expected response: `HTTP/1.1 200 OK` with `{"received":true,"event":"verification.successful","request_id":"req-123",...}`.

---

## Runnable Examples & CLI Tool

| File | Run Command | What It Demonstrates |
| --- | --- | --- |
| `examples/01_simple_procedural.php` | `php examples/01_simple_procedural.php [+919876543210 login]` | Minimal procedural request, cache check, reuse notice, and verify flow. |
| `examples/02_oop_usage.php` | `php examples/02_oop_usage.php [+919876543210 login]` | Full OOP lifecycle: `getConfig()`, `request()`, 1-Click URLs, `status()`, `resend()`, `verify()`. |
| `examples/03_login_form_demo.php` | `php -S 127.0.0.1:8000` → `/examples/03_login_form_demo.php` | 2-step login UI with CSRF tokens, OTP verify, 1-Click WhatsApp + status check, and cached sign-in. |
| `examples/04_ajax_backend.php` | `POST /examples/04_ajax_backend.php` | Single-file JSON controller enforcing `POST` on mutating actions (`request`, `verify`, `resend`). |
| `examples/05_webhook_handler.php` | `POST /examples/05_webhook_handler.php` | Annotated fail-closed webhook handler with idempotent DB update pattern. |
| `test_cli.php` | `php test_cli.php [--config-only \| --phone=+91... \| --email=...]` | Interactive CLI test harness with targeted diagnostics and CI-friendly exit codes. |

---

## Testing & CI

```bash
# Syntax check every PHP file
find . -name "*.php" -not -path "./vendor/*" -exec php -l {} \;

# Run unit tests + local HTTP integration tests (mock API + live api/webhook.php)
php tests/sdk_test.php
```

GitHub Actions (`.github/workflows/ci.yml`) runs both checks across PHP **7.4, 8.0, 8.1, 8.2, 8.3, and 8.4**.

---

## Security & Production Checklist

1. **Never commit `config.php`** (it is listed in `.gitignore`) and block direct web access via Apache/Nginx rules.
2. **Never expose `WACM_SECRET_KEY`** (`vsec_...`) or `WACM_WEBHOOK_SECRET` in frontend JavaScript or mobile apps.
3. **Keep `WACM_DEBUG=false`** in production so exception messages and internal logs stay private.
4. **Set `WACM_ALLOWED_ORIGINS`** explicitly if calling `api/*.php` from a different origin.
5. **Use HTTPS** in production for both outbound API traffic and your `api/webhook.php` URL.
6. **Keep server clock synced (NTP)** — WACM rejects HMAC timestamps skewed by more than 300 seconds.

---

## Troubleshooting

| Symptom / Status | Likely Cause | Fix |
| --- | --- | --- |
| `401 Missing/Invalid public key` | Empty, placeholder, or revoked `WACM_PUBLIC_KEY`. | Verify `vpub_...` in `config.php` or env vars against WACM Dashboard. |
| `401 Invalid signature` | Wrong `WACM_SECRET_KEY`, clock skew > 300s, or leading slash in custom signing. | Check full 64 chars after `vsec_` (watch `I`/`l` visually), sync server time via NTP, or use `WacmVerification::buildSignature()`. |
| `422 Validation failed` | Missing `identifier`/`request_id`/`code` or malformed phone/UUID. | Pass E.164 phone or valid email and UUID `request_id`. |
| `429 Too Many Requests` | Rate limit (`30/min`) or anti-fraud/OTP-bombing rule triggered. | Back off, pass real end-user `ip_address`/`user_agent`, and check profile fraud settings. |
| `500 Webhook signing secret is not configured` | Neither `WACM_WEBHOOK_SECRET` nor `WACM_SECRET_KEY` is set (or placeholder). | Set a real secret so `api/webhook.php` can verify signatures. |
| `502` / `http_code: 0` | Network error, DNS failure, timeout, or unreachable `WACM_BASE_URL`. | Verify outbound HTTPS access, `WACM_BASE_URL`, and `WACM_TIMEOUT`. |
| Local SSL error (`cURL error 60`) | Missing CA bundle on local Windows/macOS PHP install. | Configure `curl.cainfo` in `php.ini` with a current `cacert.pem` (never disable `CURLOPT_SSL_VERIFYPEER`). |
| `PHP cURL extension is required` | `ext-curl` not installed/enabled. | Install/enable PHP's `curl` extension and restart PHP/web server. |

---

## Links

- Website: https://wacm.in
- Dashboard: https://app.wacm.in
- Companion Node.js Starter: https://github.com/mehtaparam/wacm-verification-node-starter

## License

MIT License — free to use, modify, and distribute. See [LICENSE](LICENSE).
