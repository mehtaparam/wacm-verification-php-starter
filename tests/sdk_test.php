<?php
/**
 * Zero-dependency unit & HTTP integration tests for WACM Verification Core PHP Starter.
 * Works on PHP 7.4 through PHP 8.4+.
 * Run: php tests/sdk_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';

use Wacm\Verification\WacmVerification;

$passed = 0;
$failed = 0;
$startedServers = [];
$tempFiles = [];

function assertSameValue($expected, $actual, string $label): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        echo "  ✓ {$label}\n";
        $passed++;
    } else {
        echo "  ✗ {$label}\n    Expected: " . var_export($expected, true) . "\n    Actual:   " . var_export($actual, true) . "\n";
        $failed++;
    }
}

function assertThrows(callable $fn, string $expectedClass, string $label): void
{
    global $passed, $failed;
    try {
        $fn();
        echo "  ✗ {$label}\n    Expected exception: {$expectedClass}, none thrown\n";
        $failed++;
    } catch (\Throwable $e) {
        if ($e instanceof $expectedClass) {
            echo "  ✓ {$label}\n";
            $passed++;
        } else {
            echo "  ✗ {$label}\n    Expected exception: {$expectedClass}, got: " . get_class($e) . " ({$e->getMessage()})\n";
            $failed++;
        }
    }
}

/**
 * Find an available TCP port on 127.0.0.1.
 */
function pickFreePort(): int
{
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($sock === false) {
        throw new \RuntimeException("Unable to bind ephemeral port: {$errstr} ({$errno})");
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    if ($name === false) {
        throw new \RuntimeException('Unable to read bound socket address.');
    }
    $parts = explode(':', $name);
    return (int) end($parts);
}

/**
 * Start a built-in PHP HTTP server and wait until it accepts TCP connections.
 *
 * @param array<int, string> $args
 * @param array<string, string>|null $env
 * @return array{process: resource, pipes: array<int, resource>, port: int}
 */
function startPhpServer(array $args, ?array $env = null): array
{
    global $startedServers;
    $port = pickFreePort();
    $cmd = array_merge([PHP_BINARY, '-S', "127.0.0.1:{$port}"], $args);

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($cmd, $descriptors, $pipes, null, $env);
    if (!is_resource($process)) {
        throw new \RuntimeException('Failed to start php -S test server.');
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $handle = ['process' => $process, 'pipes' => $pipes, 'port' => $port];
    $startedServers[] = $handle;

    $deadline = microtime(true) + 5.0;
    while (microtime(true) < $deadline) {
        $conn = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($conn)) {
            fclose($conn);
            return $handle;
        }
        usleep(50000);
    }

    throw new \RuntimeException("Timed out waiting for php -S on port {$port}.");
}

/**
 * @param array{process: resource, pipes: array<int, resource>, port: int} $handle
 */
function stopPhpServer(array $handle): void
{
    if (is_resource($handle['process'])) {
        proc_terminate($handle['process']);
        foreach ($handle['pipes'] as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($handle['process']);
    }
}

/**
 * Minimal HTTP helper returning [status, headersLower, body].
 *
 * @param array<int, string> $headers
 * @return array{status: int, headers: array<string, string>, body: string}
 */
function httpCall(string $method, string $url, array $headers = [], ?string $body = null): array
{
    $ch = curl_init($url);
    $respHeaders = [];
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $headerLine) use (&$respHeaders): int {
        $len = strlen($headerLine);
        $parts = explode(':', $headerLine, 2);
        if (count($parts) === 2) {
            $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
        }
        return $len;
    });
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $rawBody = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status' => $status,
        'headers' => $respHeaders,
        'body' => is_string($rawBody) ? $rawBody : '',
    ];
}

register_shutdown_function(function (): void {
    global $startedServers, $tempFiles;
    foreach ($startedServers as $server) {
        stopPhpServer($server);
    }
    foreach ($tempFiles as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
});

echo "Running WACM Verification PHP SDK tests...\n";

// 1. signablePath strips leading slashes to match Laravel $request->path()
assertSameValue(
    'api/v1/verification/request',
    WacmVerification::signablePath('https://app.wacm.in/api/v1/verification/request'),
    'signablePath strips leading slash on /request'
);
assertSameValue(
    'api/v1/verification/config',
    WacmVerification::signablePath('https://app.wacm.in/api/v1/verification/config'),
    'signablePath strips leading slash on /config'
);

// 2. buildSignature matches Laravel VerificationApiAuth formula exactly
$ts = 1766210000;
$secret = 'vsec_test_secret_1234567890';
$body = '{"identifier":"+919876543210","channel":"whatsapp","purpose":"login"}';
$expectedSig = base64_encode(hash_hmac('sha256', "{$ts}.POST.api/v1/verification/request.{$body}", $secret, true));
assertSameValue(
    $expectedSig,
    WacmVerification::buildSignature($ts, 'POST', 'https://app.wacm.in/api/v1/verification/request', $body, $secret),
    'buildSignature matches Laravel HMAC-SHA256 formula'
);

// 3. extractOneClickUrl, extractOneClickIntentUrl, and isCachedVerification helpers
$sampleRequestResponse = [
    'success' => true,
    'request_id' => 'uuid-1',
    'mobile_actions' => [
        'one_click_whatsapp' => [
            'enabled' => true,
            'intent_url' => 'whatsapp://send?phone=919876543210&text=Verify',
            'universal_url' => 'https://wa.me/919876543210?text=Verify',
        ],
    ],
];
assertSameValue(
    'https://wa.me/919876543210?text=Verify',
    WacmVerification::extractOneClickUrl($sampleRequestResponse),
    'extractOneClickUrl extracts universal_url'
);
assertSameValue(
    'https://wa.me/919876543210?text=Verify',
    wacm_extract_one_click_url($sampleRequestResponse),
    'wacm_extract_one_click_url helper extracts universal_url'
);
assertSameValue(
    'whatsapp://send?phone=919876543210&text=Verify',
    WacmVerification::extractOneClickIntentUrl($sampleRequestResponse),
    'extractOneClickIntentUrl extracts intent_url'
);
assertSameValue(null, WacmVerification::extractOneClickUrl(['success' => true]), 'extractOneClickUrl returns null when missing');
assertSameValue(null, WacmVerification::extractOneClickIntentUrl(['success' => true]), 'extractOneClickIntentUrl returns null when missing');
assertSameValue(true, WacmVerification::isCachedVerification(['success' => true, 'cached' => true, 'verified' => true]), 'isCachedVerification detects cached verified response');
assertSameValue(true, wacm_is_cached_verification(['success' => true, 'cached' => true, 'verified' => true]), 'wacm_is_cached_verification detects cached verified response');
assertSameValue(false, WacmVerification::isCachedVerification(['success' => true, 'request_id' => 'abc']), 'isCachedVerification returns false for normal response');

// 4. formatPhone edge cases
assertSameValue('+919876543210', WacmVerification::formatPhone('9876543210'), 'formatPhone prepends default country code');
assertSameValue('+919876543210', WacmVerification::formatPhone('09876543210'), 'formatPhone strips leading zero');
assertSameValue('+919876543210', WacmVerification::formatPhone('00919876543210'), 'formatPhone strips international 00 prefix');
assertSameValue('+14155550199', WacmVerification::formatPhone('+1 (415) 555-0199'), 'formatPhone preserves international number');
assertSameValue('', WacmVerification::formatPhone(''), 'formatPhone handles empty string');

// 5. Client-side validation and base_url scheme check
assertThrows(
    function (): void {
        new WacmVerification(['base_url' => 'ftp://invalid.example/api']);
    },
    \InvalidArgumentException::class,
    'constructor rejects non-http(s) base_url'
);
$validatorClient = new WacmVerification(['public_key' => 'vpub_test', 'secret_key' => $secret]);
$emptyReq = $validatorClient->request('   ');
assertSameValue(false, $emptyReq['success'], 'request() rejects empty identifier');
assertSameValue(400, $emptyReq['http_code'], 'request() returns 400 on empty identifier');

$emptyVerify = $validatorClient->verify('', '123456');
assertSameValue(false, $emptyVerify['verified'], 'verify() rejects empty request_id');
assertSameValue(false, $emptyVerify['success'], 'verify() sets success=false on empty request_id');
assertSameValue(400, $emptyVerify['http_code'], 'verify() returns 400 on empty request_id');

$emptyVerifyCode = $validatorClient->verify('uuid-1', '  ');
assertSameValue(false, $emptyVerifyCode['verified'], 'verify() rejects empty code');
assertSameValue(400, $emptyVerifyCode['http_code'], 'verify() returns 400 on empty code');

$emptyStatus = $validatorClient->status('   ');
assertSameValue(false, $emptyStatus['success'], 'status() rejects empty request_id');
assertSameValue(false, $emptyStatus['is_verified'], 'status() sets is_verified=false on empty request_id');
assertSameValue(400, $emptyStatus['http_code'], 'status() returns 400 on empty request_id');

$emptyResend = $validatorClient->resend('');
assertSameValue(false, $emptyResend['success'], 'resend() rejects empty request_id');
assertSameValue(400, $emptyResend['http_code'], 'resend() returns 400 on empty request_id');

// 6. verifyWebhookSignature timing-safe verification + secret precedence
$client = new WacmVerification(['public_key' => 'vpub_test', 'secret_key' => $secret]);
$rawWebhook = '{"event":"verification.successful","data":{"request_id":"abc","identifier":"+919876543210"}}';
$validWebhookSig = base64_encode(hash_hmac('sha256', $rawWebhook, $secret, true));
assertSameValue(true, $client->verifyWebhookSignature($rawWebhook, $validWebhookSig), 'verifyWebhookSignature accepts valid signature');
assertSameValue(false, $client->verifyWebhookSignature($rawWebhook . ' ', $validWebhookSig), 'verifyWebhookSignature rejects tampered body');
assertSameValue(false, $client->verifyWebhookSignature($rawWebhook, 'bad'), 'verifyWebhookSignature rejects invalid signature');
assertSameValue(false, $client->verifyWebhookSignature($rawWebhook, null), 'verifyWebhookSignature rejects null signature');

$customWebhookSecret = 'whsec_custom_9876543210';
$customWebhookSig = base64_encode(hash_hmac('sha256', $rawWebhook, $customWebhookSecret, true));
$clientWithWebhookSecret = new WacmVerification([
    'public_key' => 'vpub_test',
    'secret_key' => $secret,
    'webhook_secret' => $customWebhookSecret,
]);
assertSameValue(true, $clientWithWebhookSecret->verifyWebhookSignature($rawWebhook, $customWebhookSig), 'verifyWebhookSignature uses constructor webhook_secret');
assertSameValue(false, $clientWithWebhookSecret->verifyWebhookSignature($rawWebhook, $validWebhookSig), 'verifyWebhookSignature prefers webhook_secret over secret_key');

$clientWithPlaceholderWebhook = new WacmVerification([
    'public_key' => 'vpub_test',
    'secret_key' => $secret,
    'webhook_secret' => 'vsec_your_placeholder_here',
]);
assertSameValue(true, $clientWithPlaceholderWebhook->verifyWebhookSignature($rawWebhook, $validWebhookSig), 'verifyWebhookSignature falls back to secret_key when webhook_secret is placeholder');

// Procedural wacm_verify_webhook wrapper
wacm_client(['public_key' => 'vpub_test', 'secret_key' => $secret]);
assertSameValue(true, wacm_verify_webhook($rawWebhook, $validWebhookSig), 'wacm_verify_webhook validates valid signature');
assertSameValue(false, wacm_verify_webhook($rawWebhook, 'bad'), 'wacm_verify_webhook rejects invalid signature');

// 7. Placeholder detection
assertSameValue(true, WacmVerification::isPlaceholderKey('vpub_your_public_key_here'), 'detects vpub placeholder');
assertSameValue(true, WacmVerification::isPlaceholderSecret('vsec_your_secret_key_here'), 'detects vsec placeholder');
assertSameValue(false, WacmVerification::isPlaceholderKey('vpub_test_key_1234567890'), 'accepts non-placeholder vpub key');

// 8. Static checks on api/webhook.php and examples/05_webhook_handler.php
$webhookSrc = (string) file_get_contents(__DIR__ . '/../api/webhook.php');
assertSameValue(
    true,
    strpos($webhookSrc, 'use Wacm\\Verification\\WacmVerification;') !== false,
    'api/webhook.php imports Wacm\Verification\WacmVerification'
);
assertSameValue(
    false,
    strpos($webhookSrc, 'Access-Control-Allow-Origin') !== false,
    'api/webhook.php emits no CORS headers'
);

$exampleWebhookPath = __DIR__ . '/../examples/05_webhook_handler.php';
assertSameValue(true, is_file($exampleWebhookPath), 'examples/05_webhook_handler.php exists');
$exampleWebhookSrc = (string) file_get_contents($exampleWebhookPath);
assertSameValue(
    true,
    strpos($exampleWebhookSrc, 'use Wacm\\Verification\\WacmVerification;') !== false,
    'examples/05_webhook_handler.php imports Wacm\Verification\WacmVerification'
);
assertSameValue(
    true,
    strpos($exampleWebhookSrc, 'http_response_code(500)') !== false,
    'examples/05_webhook_handler.php fails closed with 500 when unconfigured'
);
assertSameValue(
    false,
    strpos($exampleWebhookSrc, 'Access-Control-Allow-Origin') !== false,
    'examples/05_webhook_handler.php emits no CORS headers'
);

// 9. wacm_http_status maps connection errors (0) to 502
assertSameValue(502, wacm_http_status(0), 'wacm_http_status maps 0 to 502');
assertSameValue(422, wacm_http_status(422), 'wacm_http_status preserves 422');

// 10. End-to-end HTTP tests against a temporary local mock WACM API server
echo "\nRunning local mock HTTP integration tests...\n";
$mockRouterPath = sys_get_temp_dir() . '/wacm_mock_router_' . getmypid() . '_' . mt_rand(1000, 9999) . '.php';
$tempFiles[] = $mockRouterPath;
$mockRouterCode = <<<'PHP'
<?php
header('Content-Type: application/json');
$uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$rawBody = file_get_contents('php://input') ?: '';
$decoded = json_decode($rawBody, true);
$headers = [
    'x-public-key' => $_SERVER['HTTP_X_PUBLIC_KEY'] ?? null,
    'x-timestamp' => $_SERVER['HTTP_X_TIMESTAMP'] ?? null,
    'x-signature' => $_SERVER['HTTP_X_SIGNATURE'] ?? null,
];

if ($uri === '/api/v1/verification/config' && $method === 'GET') {
    echo json_encode([
        'status' => 'active',
        'profile_id' => 'prof-uuid-1',
        'profile_name' => 'Default Verification Profile',
        'channels' => ['whatsapp', 'email'],
        'echo_headers' => $headers,
    ]);
    exit;
}

if ($uri === '/api/v1/verification/request' && $method === 'POST') {
    if (is_array($decoded) && ($decoded['identifier'] ?? '') === '+919999999999') {
        echo json_encode([
            'success' => true,
            'cached' => true,
            'verified' => true,
            'profile_id' => 'prof-uuid-1',
        ]);
        exit;
    }
    echo json_encode([
        'success' => true,
        'request_id' => '11111111-1111-4111-8111-111111111111',
        'profile_id' => 'prof-uuid-1',
        'mobile_actions' => [
            'one_click_whatsapp' => [
                'enabled' => true,
                'intent_url' => 'whatsapp://send?phone=919876543210&text=Verify',
                'universal_url' => 'https://wa.me/919876543210?text=Verify',
            ],
            'polling_url' => '/api/v1/verification/status/11111111-1111-4111-8111-111111111111',
        ],
        'echo_headers' => $headers,
        'echo_raw_body' => $rawBody,
        'echo_payload' => $decoded,
    ]);
    exit;
}

if ($uri === '/api/v1/verification/verify' && $method === 'POST') {
    echo json_encode([
        'verified' => true,
        'trust_key' => 'trust_abc123',
        'echo_payload' => $decoded,
    ]);
    exit;
}

if (strpos($uri, '/api/v1/verification/status/') === 0 && $method === 'GET') {
    echo json_encode([
        'status' => 'verified',
        'is_verified' => true,
        'trust_key' => 'trust_abc123',
        'channel' => 'whatsapp',
    ]);
    exit;
}

if ($uri === '/api/v1/verification/resend' && $method === 'POST') {
    echo json_encode([
        'success' => true,
        'message' => 'Resend initiated',
        'echo_payload' => $decoded,
    ]);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'Not found']);
PHP;
file_put_contents($mockRouterPath, $mockRouterCode);

$mockServer = startPhpServer([$mockRouterPath]);
$mockBaseUrl = "http://127.0.0.1:{$mockServer['port']}/api/v1/verification";
$publicKey = 'vpub_test_public_key_1234567890';
$secretKey = 'vsec_test_secret_key_0987654321';

$httpClient = new WacmVerification([
    'base_url' => $mockBaseUrl,
    'public_key' => $publicKey,
    'secret_key' => $secretKey,
    'timeout' => 5,
]);

// GET /config signing
$cfg = $httpClient->getConfig();
assertSameValue(200, $cfg['http_code'], 'HTTP GET /config returns 200');
assertSameValue('Default Verification Profile', $cfg['profile_name'], 'HTTP GET /config returns profile_name');
assertSameValue($publicKey, $cfg['echo_headers']['x-public-key'], 'HTTP GET /config sends X-Public-Key');
$expectedGetSig = base64_encode(hash_hmac('sha256', $cfg['echo_headers']['x-timestamp'] . '.GET.api/v1/verification/config.', $secretKey, true));
assertSameValue($expectedGetSig, $cfg['echo_headers']['x-signature'], 'HTTP GET /config sends exact Laravel HMAC signature');

// POST /request signing & all options
$reqRes = $httpClient->request('9876543210', [
    'purpose' => 'login',
    'profile_id' => 'prof-uuid-custom',
    'silent' => true,
    'trust_key' => 'trust_prev_1',
    'captcha_token' => 'cap_tok_1',
]);
assertSameValue(true, $reqRes['success'], 'HTTP POST /request succeeds');
assertSameValue('11111111-1111-4111-8111-111111111111', $reqRes['request_id'], 'HTTP POST /request returns request_id');
assertSameValue('https://wa.me/919876543210?text=Verify', WacmVerification::extractOneClickUrl($reqRes), 'HTTP POST /request parses universal_url');
assertSameValue('+919876543210', $reqRes['echo_payload']['identifier'], 'HTTP POST /request formats phone to E.164');
assertSameValue('whatsapp', $reqRes['echo_payload']['channel'], 'HTTP POST /request defaults phone to whatsapp');
assertSameValue('login', $reqRes['echo_payload']['purpose'], 'HTTP POST /request forwards purpose');
assertSameValue('prof-uuid-custom', $reqRes['echo_payload']['profile_id'], 'HTTP POST /request forwards profile_id');
assertSameValue(true, $reqRes['echo_payload']['silent'], 'HTTP POST /request forwards silent');
assertSameValue('trust_prev_1', $reqRes['echo_payload']['trust_key'], 'HTTP POST /request forwards trust_key');
assertSameValue('cap_tok_1', $reqRes['echo_payload']['captcha_token'], 'HTTP POST /request forwards captcha_token');
$expectedPostSig = base64_encode(hash_hmac(
    'sha256',
    $reqRes['echo_headers']['x-timestamp'] . '.POST.api/v1/verification/request.' . $reqRes['echo_raw_body'],
    $secretKey,
    true
));
assertSameValue($expectedPostSig, $reqRes['echo_headers']['x-signature'], 'HTTP POST /request sends exact Laravel HMAC signature');

// Email auto-channel and unsigned mode (no secret_key)
$unsignedClient = new WacmVerification([
    'base_url' => $mockBaseUrl,
    'public_key' => $publicKey,
    'timeout' => 5,
]);
$emailReq = $unsignedClient->request('Alice@Example.com');
assertSameValue('alice@example.com', $emailReq['echo_payload']['identifier'], 'email identifier is lowercased');
assertSameValue('email', $emailReq['echo_payload']['channel'], 'email identifier auto-selects email channel');
assertSameValue(null, $emailReq['echo_headers']['x-signature'], 'unsigned client omits X-Signature header');

// Cached verification response
$cachedReq = $httpClient->request('+919999999999');
assertSameValue(true, WacmVerification::isCachedVerification($cachedReq), 'HTTP POST /request handles cached verification');

// verify, status, resend
$verifyRes = $httpClient->verify('11111111-1111-4111-8111-111111111111', '123456');
assertSameValue(true, $verifyRes['verified'], 'HTTP POST /verify returns verified=true');
assertSameValue('trust_abc123', $verifyRes['trust_key'], 'HTTP POST /verify returns trust_key');
assertSameValue('123456', $verifyRes['echo_payload']['code'], 'HTTP POST /verify sends trimmed code');

$statusRes = $httpClient->status('11111111-1111-4111-8111-111111111111');
assertSameValue(true, $statusRes['is_verified'], 'HTTP GET /status returns is_verified=true');
assertSameValue('verified', $statusRes['status'], 'HTTP GET /status returns status=verified');

$resendRes = $httpClient->resend('11111111-1111-4111-8111-111111111111');
assertSameValue(true, $resendRes['success'], 'HTTP POST /resend returns success=true');

// Unreachable endpoint
$deadClient = new WacmVerification([
    'base_url' => 'http://127.0.0.1:1/api/v1/verification',
    'public_key' => $publicKey,
    'timeout' => 2,
]);
$deadRes = $deadClient->getConfig();
assertSameValue(false, $deadRes['success'], 'unreachable server returns success=false');
assertSameValue(0, $deadRes['http_code'], 'unreachable server returns http_code=0');

stopPhpServer($mockServer);

// 11. Live HTTP tests against api/webhook.php
$starterDir = realpath(__DIR__ . '/..');
if ($starterDir === false) {
    throw new \RuntimeException('Failed to resolve starter directory.');
}

// 11a. With WACM_SECRET_KEY configured
$baseEnv = array_merge($_ENV, [
    'PATH' => (string) (getenv('PATH') ?: '/usr/bin:/bin'),
    'WACM_SECRET_KEY' => $secretKey,
    'WACM_WEBHOOK_SECRET' => '',
]);
$webhookServer = startPhpServer(['-t', $starterDir], $baseEnv);
$webhookUrl = "http://127.0.0.1:{$webhookServer['port']}/api/webhook.php";

$whGet = httpCall('GET', $webhookUrl);
assertSameValue(405, $whGet['status'], 'api/webhook.php rejects GET with 405');

$whEmpty = httpCall('POST', $webhookUrl, ['Content-Type: application/json'], '');
assertSameValue(400, $whEmpty['status'], 'api/webhook.php rejects empty POST with 400');

$whPayload = '{"event":"verification.successful","data":{"request_id":"req-123","identifier":"+919876543210"}}';
$whBadSig = httpCall('POST', $webhookUrl, ['Content-Type: application/json', 'X-Signature: invalid'], $whPayload);
assertSameValue(401, $whBadSig['status'], 'api/webhook.php rejects invalid signature with 401');

$whGoodSig = base64_encode(hash_hmac('sha256', $whPayload, $secretKey, true));
$whOk = httpCall('POST', $webhookUrl, [
    'Content-Type: application/json',
    'Origin: https://evil.example',
    'X-Signature: ' . $whGoodSig,
], $whPayload);
assertSameValue(200, $whOk['status'], 'api/webhook.php accepts valid HMAC signature with 200');
assertSameValue(false, isset($whOk['headers']['access-control-allow-origin']), 'api/webhook.php sends no Access-Control-Allow-Origin header');
$whOkJson = json_decode($whOk['body'], true);
assertSameValue(true, is_array($whOkJson) && ($whOkJson['received'] ?? false) === true, 'api/webhook.php returns received=true');
assertSameValue('req-123', $whOkJson['request_id'] ?? null, 'api/webhook.php echoes request_id');

stopPhpServer($webhookServer);

// 11b. Fail closed when neither WACM_WEBHOOK_SECRET nor WACM_SECRET_KEY is configured
$unsetEnv = array_merge($_ENV, [
    'PATH' => (string) (getenv('PATH') ?: '/usr/bin:/bin'),
    'WACM_SECRET_KEY' => '',
    'WACM_WEBHOOK_SECRET' => '',
]);
$webhookNoSecretServer = startPhpServer(['-t', $starterDir], $unsetEnv);
$whNoSecretUrl = "http://127.0.0.1:{$webhookNoSecretServer['port']}/api/webhook.php";
$whFailClosed = httpCall('POST', $whNoSecretUrl, ['Content-Type: application/json'], $whPayload);
assertSameValue(500, $whFailClosed['status'], 'api/webhook.php fails closed with 500 when no secret is configured');
stopPhpServer($webhookNoSecretServer);

echo "\nResults: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
