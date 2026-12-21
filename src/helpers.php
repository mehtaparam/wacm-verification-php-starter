<?php
/**
 * WACM Verification Procedural Helpers
 */

require_once __DIR__ . '/WacmVerification.php';

use Wacm\Verification\WacmVerification;

if (!function_exists('wacm_load_config')) {
    /**
     * Load config.php if present, falling back to config.example.php so fresh clones work cleanly.
     */
    function wacm_load_config(string $baseDir): void
    {
        $configFile = rtrim($baseDir, '/\\') . '/config.php';
        $exampleFile = rtrim($baseDir, '/\\') . '/config.example.php';
        if (file_exists($configFile)) {
            require_once $configFile;
        } elseif (file_exists($exampleFile)) {
            require_once $exampleFile;
        }
    }
}

if (!function_exists('wacm_send_cors_headers')) {
    /**
     * Emit CORS headers only when the request Origin matches WACM_ALLOWED_ORIGINS.
     *
     * @param array<int, string> $allowedMethods
     */
    function wacm_send_cors_headers(array $allowedMethods): void
    {
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
        if ($origin === '') {
            return;
        }

        $rawAllowlist = defined('WACM_ALLOWED_ORIGINS') ? (string) WACM_ALLOWED_ORIGINS : '';
        $allowed = array_values(array_filter(array_map('trim', explode(',', $rawAllowlist))));

        if ($allowed === [] || !in_array($origin, $allowed, true)) {
            return;
        }

        header('Vary: Origin');
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: ' . implode(', ', $allowedMethods));
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Access-Control-Max-Age: 86400');
    }
}

if (!function_exists('wacm_http_status')) {
    /**
     * Map SDK http_code to a safe HTTP status (connection failures become 502 Bad Gateway).
     */
    function wacm_http_status($httpCode, int $fallback = 200): int
    {
        $code = (int) $httpCode;
        if ($code === 0) {
            return 502;
        }
        return ($code >= 200 && $code < 600) ? $code : $fallback;
    }
}

if (!function_exists('wacm_client')) {
    /**
     * @param array<string, mixed>|null $config
     */
    function wacm_client(?array $config = null): WacmVerification
    {
        static $instance = null;
        if ($instance === null || $config !== null) {
            $instance = new WacmVerification($config ?? []);
        }
        return $instance;
    }
}

if (!function_exists('wacm_config')) {
    /**
     * @return array<string, mixed>
     */
    function wacm_config(): array
    {
        return wacm_client()->getConfig();
    }
}

if (!function_exists('wacm_request')) {
    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    function wacm_request(string $identifier, array $options = []): array
    {
        return wacm_client()->request($identifier, $options);
    }
}

if (!function_exists('wacm_verify')) {
    /**
     * @return array<string, mixed>
     */
    function wacm_verify(string $requestId, string $code): array
    {
        return wacm_client()->verify($requestId, $code);
    }
}

if (!function_exists('wacm_status')) {
    /**
     * @return array<string, mixed>
     */
    function wacm_status(string $requestId): array
    {
        return wacm_client()->status($requestId);
    }
}

if (!function_exists('wacm_resend')) {
    /**
     * @return array<string, mixed>
     */
    function wacm_resend(string $requestId): array
    {
        return wacm_client()->resend($requestId);
    }
}

if (!function_exists('wacm_format_phone')) {
    function wacm_format_phone(string $phone, string $defaultCountryCode = '91'): string
    {
        return WacmVerification::formatPhone($phone, $defaultCountryCode);
    }
}

if (!function_exists('wacm_verify_webhook')) {
    function wacm_verify_webhook(string $payload, ?string $signatureHeader, ?string $webhookSecret = null): bool
    {
        return wacm_client()->verifyWebhookSignature($payload, $signatureHeader, $webhookSecret);
    }
}

if (!function_exists('wacm_extract_one_click_url')) {
    /**
     * @param array<string, mixed> $response
     */
    function wacm_extract_one_click_url(array $response): ?string
    {
        return WacmVerification::extractOneClickUrl($response);
    }
}

if (!function_exists('wacm_is_cached_verification')) {
    /**
     * @param array<string, mixed> $response
     */
    function wacm_is_cached_verification(array $response): bool
    {
        return WacmVerification::isCachedVerification($response);
    }
}
