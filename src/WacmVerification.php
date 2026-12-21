<?php

namespace Wacm\Verification;

/**
 * WACM Verification SDK (Core PHP)
 *
 * Standalone, zero-dependency client class for WACM Omnichannel OTP & 1-Click WhatsApp Verification.
 * Works with PHP 7.4 through PHP 8.4+.
 */
class WacmVerification
{
    protected string $baseUrl;
    protected string $publicKey;
    protected ?string $secretKey;
    protected ?string $webhookSecret;
    protected ?string $profileId;
    protected string $defaultChannel;
    protected string $defaultPurpose;
    protected bool $debug;
    protected int $timeout;

    /**
     * @param array<string, mixed> $config Optional configuration options
     */
    public function __construct(array $config = [])
    {
        $rawBaseUrl = trim((string) (
            $config['base_url']
            ?? (defined('WACM_BASE_URL') ? WACM_BASE_URL : (getenv('WACM_BASE_URL') ?: 'https://app.wacm.in/api/v1/verification'))
        ));
        if (strpos($rawBaseUrl, 'https://') !== 0 && strpos($rawBaseUrl, 'http://') !== 0) {
            throw new \InvalidArgumentException("Invalid WACM_BASE_URL \"{$rawBaseUrl}\". Must start with https:// or http://.");
        }
        $this->baseUrl = rtrim($rawBaseUrl, '/');

        $this->publicKey = trim((string) (
            $config['public_key']
            ?? (defined('WACM_PUBLIC_KEY') ? WACM_PUBLIC_KEY : (getenv('WACM_PUBLIC_KEY') ?: ''))
        ));

        $rawSecret = trim((string) (
            $config['secret_key']
            ?? (defined('WACM_SECRET_KEY') ? WACM_SECRET_KEY : (getenv('WACM_SECRET_KEY') ?: ''))
        ));
        $this->secretKey = ($rawSecret !== '' && !self::isPlaceholderSecret($rawSecret)) ? $rawSecret : null;

        $rawWebhookSecret = trim((string) (
            $config['webhook_secret']
            ?? (defined('WACM_WEBHOOK_SECRET') ? WACM_WEBHOOK_SECRET : (getenv('WACM_WEBHOOK_SECRET') ?: ''))
        ));
        $this->webhookSecret = ($rawWebhookSecret !== '' && !self::isPlaceholderSecret($rawWebhookSecret)) ? $rawWebhookSecret : null;

        $rawProfile = trim((string) (
            $config['profile_id']
            ?? (defined('WACM_PROFILE_ID') ? WACM_PROFILE_ID : (getenv('WACM_PROFILE_ID') ?: ''))
        ));
        $this->profileId = $rawProfile !== '' ? $rawProfile : null;

        $rawChannel = strtolower(trim((string) (
            $config['default_channel']
            ?? (defined('WACM_DEFAULT_CHANNEL') ? WACM_DEFAULT_CHANNEL : (getenv('WACM_DEFAULT_CHANNEL') ?: 'whatsapp'))
        )));
        $this->defaultChannel = $rawChannel === 'email' ? 'email' : 'whatsapp';

        $this->defaultPurpose = trim((string) (
            $config['default_purpose']
            ?? (defined('WACM_DEFAULT_PURPOSE') ? WACM_DEFAULT_PURPOSE : (getenv('WACM_DEFAULT_PURPOSE') ?: 'login'))
        ));

        $this->debug = (bool) (
            $config['debug']
            ?? (defined('WACM_DEBUG') ? WACM_DEBUG : filter_var(getenv('WACM_DEBUG') ?: false, FILTER_VALIDATE_BOOLEAN))
        );

        $rawTimeout = $config['timeout']
            ?? (defined('WACM_TIMEOUT') ? WACM_TIMEOUT : (getenv('WACM_TIMEOUT') ?: 15));
        $this->timeout = max(1, (int) $rawTimeout);
    }

    /**
     * Check whether a key value is empty or a template placeholder.
     */
    public static function isPlaceholderKey(?string $value): bool
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return true;
        }
        return strpos($trimmed, 'vpub_your_') === 0
            || strpos($trimmed, 'vsec_your_') === 0
            || strpos($trimmed, 'pk_live_your_') === 0
            || strpos($trimmed, 'sk_live_your_') === 0;
    }

    /**
     * Check whether a secret value is a template placeholder.
     */
    public static function isPlaceholderSecret(?string $value): bool
    {
        $trimmed = trim((string) $value);
        return $trimmed === ''
            || strpos($trimmed, 'vsec_your_') === 0
            || strpos($trimmed, 'sk_live_your_') === 0;
    }

    /**
     * Extract the signable path matching Laravel's $request->path() (no leading slash).
     */
    public static function signablePath(string $url): string
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        return ltrim($path, '/');
    }

    /**
     * Extract the 1-Click WhatsApp universal URL from a /request API response.
     *
     * @param array<string, mixed> $response
     */
    public static function extractOneClickUrl(array $response): ?string
    {
        $url = $response['mobile_actions']['one_click_whatsapp']['universal_url'] ?? null;
        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Extract the 1-Click WhatsApp native intent URL (whatsapp://send?...) from a /request API response.
     *
     * @param array<string, mixed> $response
     */
    public static function extractOneClickIntentUrl(array $response): ?string
    {
        $url = $response['mobile_actions']['one_click_whatsapp']['intent_url'] ?? null;
        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Check whether a /request response was satisfied by WACM's verification cache.
     *
     * @param array<string, mixed> $response
     */
    public static function isCachedVerification(array $response): bool
    {
        return !empty($response['cached']) && !empty($response['verified']);
    }

    /**
     * Build the exact HMAC-SHA256 Base64 signature expected by WACM VerificationApiAuth.
     */
    public static function buildSignature(int $timestamp, string $method, string $urlOrPath, string $rawBody, string $secretKey): string
    {
        $path = (strpos($urlOrPath, 'http://') === 0 || strpos($urlOrPath, 'https://') === 0)
            ? self::signablePath($urlOrPath)
            : ltrim($urlOrPath, '/');
        $payload = $timestamp . '.' . strtoupper($method) . '.' . $path . '.' . $rawBody;
        return base64_encode(hash_hmac('sha256', $payload, $secretKey, true));
    }

    /**
     * Endpoint: GET /config
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->sendRequest('GET', '/config');
    }

    /**
     * Endpoint: POST /request
     *
     * @param string $identifier E.164 phone number (+919876543210) or email address
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function request(string $identifier, array $options = []): array
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return [
                'success' => false,
                'error' => 'Identifier is required (phone number or email).',
                'http_code' => 400,
            ];
        }

        $isEmail = strpos($trimmed, '@') !== false;
        $formatted = $isEmail ? strtolower($trimmed) : self::formatPhone($trimmed);
        $channel = isset($options['channel']) && $options['channel'] !== null && $options['channel'] !== ''
            ? strtolower(trim((string) $options['channel']))
            : ($isEmail ? 'email' : $this->defaultChannel);

        $payload = [
            'identifier' => $formatted,
            'channel' => $channel,
            'purpose' => !empty($options['purpose']) ? (string) $options['purpose'] : $this->defaultPurpose,
        ];

        $profileId = $options['profile_id'] ?? $this->profileId;
        if (!empty($profileId)) {
            $payload['profile_id'] = (string) $profileId;
        }

        if (isset($options['silent']) && $options['silent'] !== null) {
            $payload['silent'] = filter_var($options['silent'], FILTER_VALIDATE_BOOLEAN);
        }

        if (!empty($options['trust_key'])) {
            $payload['trust_key'] = (string) $options['trust_key'];
        }

        if (!empty($options['captcha_token'])) {
            $payload['captcha_token'] = (string) $options['captcha_token'];
        }

        $ipAddress = $options['ip_address'] ?? $this->getClientIp();
        if (!empty($ipAddress)) {
            $payload['ip_address'] = (string) $ipAddress;
        }

        $userAgent = $options['user_agent'] ?? $this->getClientUserAgent();
        if (!empty($userAgent)) {
            $payload['user_agent'] = (string) $userAgent;
        }

        return $this->sendRequest('POST', '/request', $payload);
    }

    /**
     * Endpoint: POST /verify
     *
     * @return array<string, mixed>
     */
    public function verify(string $requestId, string $code): array
    {
        $cleanRequestId = trim($requestId);
        $cleanCode = trim($code);
        if ($cleanRequestId === '' || $cleanCode === '') {
            return [
                'verified' => false,
                'success' => false,
                'error' => 'Both request_id and code are mandatory.',
                'http_code' => 400,
            ];
        }

        return $this->sendRequest('POST', '/verify', [
            'request_id' => $cleanRequestId,
            'code' => $cleanCode,
        ]);
    }

    /**
     * Endpoint: GET /status/{request_id}
     *
     * @return array<string, mixed>
     */
    public function status(string $requestId): array
    {
        $trimmed = trim($requestId);
        if ($trimmed === '') {
            return [
                'success' => false,
                'is_verified' => false,
                'error' => 'request_id is required.',
                'http_code' => 400,
            ];
        }

        $cleanRequestId = rawurlencode($trimmed);
        return $this->sendRequest('GET', "/status/{$cleanRequestId}");
    }

    /**
     * Endpoint: POST /resend
     *
     * @return array<string, mixed>
     */
    public function resend(string $requestId): array
    {
        $cleanRequestId = trim($requestId);
        if ($cleanRequestId === '') {
            return [
                'success' => false,
                'error' => 'request_id is required.',
                'http_code' => 400,
            ];
        }

        return $this->sendRequest('POST', '/resend', [
            'request_id' => $cleanRequestId,
        ]);
    }

    /**
     * Timing-safe verification of incoming HMAC-SHA256 webhook signatures from WACM.
     */
    public function verifyWebhookSignature(string $payload, ?string $signatureHeader, ?string $webhookSecret = null): bool
    {
        if (empty($signatureHeader)) {
            return false;
        }

        $candidates = [
            $webhookSecret,
            $this->webhookSecret,
            defined('WACM_WEBHOOK_SECRET') ? (string) WACM_WEBHOOK_SECRET : null,
            getenv('WACM_WEBHOOK_SECRET') !== false ? (string) getenv('WACM_WEBHOOK_SECRET') : null,
            $this->secretKey,
        ];

        $resolvedSecret = null;
        foreach ($candidates as $candidate) {
            if ($candidate !== null && !self::isPlaceholderSecret($candidate)) {
                $resolvedSecret = trim($candidate);
                break;
            }
        }

        if ($resolvedSecret === null) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $payload, $resolvedSecret, true));
        return hash_equals($expected, trim($signatureHeader));
    }

    /**
     * Format phone number to E.164 (+919876543210).
     */
    public static function formatPhone(string $phone, string $defaultCountryCode = '91'): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if ($digits === '') {
            return '';
        }

        if (strpos($digits, '00') === 0 && strlen($digits) > 11) {
            $digits = substr($digits, 2);
        } elseif (strpos($digits, '0') === 0 && strlen($digits) === 11) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10) {
            $digits = $defaultCountryCode . $digits;
        }

        return '+' . $digits;
    }

    /**
     * @param array<string, mixed>|null $data
     * @return array<string, mixed>
     */
    protected function sendRequest(string $method, string $endpoint, ?array $data = null): array
    {
        if (!function_exists('curl_init')) {
            return [
                'success' => false,
                'error' => 'PHP cURL extension is required.',
                'http_code' => 0,
            ];
        }

        $url = $this->baseUrl . $endpoint;
        $timestamp = time();
        $jsonBody = ($data !== null && $method === 'POST') ? (json_encode($data, JSON_UNESCAPED_SLASHES) ?: '{}') : '';

        $headers = [
            'Accept: application/json',
            'X-Public-Key: ' . $this->publicKey,
            'X-Timestamp: ' . $timestamp,
        ];

        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
        }

        if (!empty($this->secretKey)) {
            $signature = self::buildSignature($timestamp, $method, $url, $jsonBody, $this->secretKey);
            $headers[] = 'X-Signature: ' . $signature;
        }

        if ($this->debug) {
            $maskedKey = $this->publicKey !== '' ? substr($this->publicKey, 0, 10) . '...' : '(empty)';
            $safeBody = null;
            if ($data !== null && $method === 'POST') {
                $safeBody = $data;
                if (array_key_exists('code', $safeBody)) {
                    $safeBody['code'] = '[REDACTED]';
                }
            }
            $logPayload = [
                'method' => $method,
                'url' => $url,
                'public_key' => $maskedKey,
                'signature' => !empty($this->secretKey) ? '[REDACTED]' : '(none)',
            ];
            if ($safeBody !== null) {
                $logPayload['body'] = $safeBody;
            }
            error_log('[WACM Verification SDK] ' . (json_encode($logPayload, JSON_UNESCAPED_SLASHES) ?: 'request'));
        }

        $ch = curl_init();
        if ($ch === false) {
            return [
                'success' => false,
                'error' => 'PHP cURL extension is required.',
                'http_code' => 0,
            ];
        }
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        }

        $rawResponse = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);
        curl_close($ch);

        if ($curlErrno !== 0) {
            $errorMsg = "WACM Connection Error [{$curlErrno}]: {$curlError}";
            if ($this->debug) {
                error_log('[WACM Verification SDK] ' . $errorMsg);
            }
            return [
                'success' => false,
                'error' => $errorMsg,
                'http_code' => 0,
            ];
        }

        $decoded = json_decode((string) $rawResponse, true);
        if (!is_array($decoded)) {
            $errorMsg = "Invalid JSON response from WACM server (HTTP {$httpCode})";
            if ($this->debug) {
                error_log('[WACM Verification SDK] ' . $errorMsg . ': ' . substr((string) $rawResponse, 0, 200));
            }
            return [
                'success' => false,
                'error' => $errorMsg,
                'raw' => substr((string) $rawResponse, 0, 300),
                'http_code' => $httpCode,
            ];
        }

        $decoded['http_code'] = $httpCode;

        if ($httpCode >= 400 && !isset($decoded['success'])) {
            $decoded['success'] = false;
        }

        return $decoded;
    }

    protected function getClientIp(): ?string
    {
        $candidates = [];
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $candidates[] = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
            $candidates[] = trim($ips[0]);
        }
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidates[] = trim((string) $_SERVER['REMOTE_ADDR']);
        }

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }

        return null;
    }

    protected function getClientUserAgent(): ?string
    {
        return !empty($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : 'WACM-CorePHP-Starter/1.0';
    }
}
