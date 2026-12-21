<?php
/**
 * WACM Verification API - Configuration Template
 *
 * Copy this file to `config.php` and update the constants with your WACM credentials.
 * Obtain API keys from the WACM Dashboard: https://app.wacm.in/verification
 */

// Base URL of the WACM Verification API
defined('WACM_BASE_URL') || define('WACM_BASE_URL', getenv('WACM_BASE_URL') ?: 'https://app.wacm.in/api/v1/verification');

// Public API Key (starts with vpub_)
defined('WACM_PUBLIC_KEY') || define('WACM_PUBLIC_KEY', getenv('WACM_PUBLIC_KEY') ?: 'vpub_your_public_key_here');

// Secret API Key (Backend only, starts with vsec_)
// When provided (non-placeholder), outgoing requests are signed with HMAC-SHA256 (X-Signature & X-Timestamp).
defined('WACM_SECRET_KEY') || define('WACM_SECRET_KEY', getenv('WACM_SECRET_KEY') ?: 'vsec_your_secret_key_here');

// Optional: Custom Verification Profile UUID (leave empty to use the API key's bound or default profile)
defined('WACM_PROFILE_ID') || define('WACM_PROFILE_ID', getenv('WACM_PROFILE_ID') ?: '');

// Default Delivery Channel ('whatsapp' or 'email')
defined('WACM_DEFAULT_CHANNEL') || define('WACM_DEFAULT_CHANNEL', getenv('WACM_DEFAULT_CHANNEL') ?: 'whatsapp');

// Default Purpose Tag ('login', 'signup', 'checkout', etc.)
defined('WACM_DEFAULT_PURPOSE') || define('WACM_DEFAULT_PURPOSE', getenv('WACM_DEFAULT_PURPOSE') ?: 'login');

// Optional: Webhook secret for verifying incoming HMAC-SHA256 signatures (defaults to WACM_SECRET_KEY)
defined('WACM_WEBHOOK_SECRET') || define('WACM_WEBHOOK_SECRET', getenv('WACM_WEBHOOK_SECRET') ?: '');

// Optional: Comma-separated allowed CORS origins for api/*.php proxies.
// Leave empty for same-origin requests only.
defined('WACM_ALLOWED_ORIGINS') || define('WACM_ALLOWED_ORIGINS', getenv('WACM_ALLOWED_ORIGINS') ?: '');

// HTTP request timeout in seconds (minimum 1)
defined('WACM_TIMEOUT') || define('WACM_TIMEOUT', max(1, (int) (getenv('WACM_TIMEOUT') ?: 15)));

// Debug Mode (keep false in production; never logs raw OTP codes or signatures)
defined('WACM_DEBUG') || define('WACM_DEBUG', filter_var(getenv('WACM_DEBUG') ?: false, FILTER_VALIDATE_BOOLEAN));
