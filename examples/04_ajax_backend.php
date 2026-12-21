<?php
/**
 * Example 4: Single-File AJAX Backend Controller
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';
wacm_load_config(__DIR__ . '/..');

header('Content-Type: application/json; charset=UTF-8');
wacm_send_cors_headers(['GET', 'POST', 'OPTIONS']);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$rawInput = file_get_contents('php://input') ?: '';
$input = [];
if ($rawInput !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}
$input = array_merge($_GET, $_POST, $input);

$action = (string) ($input['action'] ?? '');
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    switch ($action) {
        case 'config':
            if ($method !== 'GET' && $method !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'error' => 'Method not allowed. Use GET or POST.']);
                exit;
            }
            $res = wacm_config();
            http_response_code(wacm_http_status($res['http_code'] ?? 200));
            echo json_encode($res);
            break;

        case 'request':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'error' => 'Method not allowed. Use POST for request action.']);
                exit;
            }
            $identifier = trim((string) ($input['identifier'] ?? $input['recipient'] ?? $input['phone'] ?? ''));
            if ($identifier === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'identifier (phone or email) is required.']);
                exit;
            }

            $isEmail = strpos($identifier, '@') !== false;
            $options = [
                'channel' => $input['channel'] ?? ($isEmail ? 'email' : 'whatsapp'),
                'purpose' => $input['purpose'] ?? 'login',
            ];
            if (!empty($input['profile_id'])) {
                $options['profile_id'] = $input['profile_id'];
            }
            if (isset($input['silent'])) {
                $options['silent'] = filter_var($input['silent'], FILTER_VALIDATE_BOOLEAN);
            }
            if (!empty($input['trust_key'])) {
                $options['trust_key'] = $input['trust_key'];
            }
            if (!empty($input['captcha_token'])) {
                $options['captcha_token'] = $input['captcha_token'];
            }

            $res = wacm_request($identifier, $options);
            http_response_code(wacm_http_status($res['http_code'] ?? 200));
            echo json_encode($res);
            break;

        case 'verify':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['verified' => false, 'success' => false, 'error' => 'Method not allowed. Use POST for verify action.']);
                exit;
            }
            $requestId = trim((string) ($input['request_id'] ?? ''));
            $code = trim((string) ($input['code'] ?? ''));
            if ($requestId === '' || $code === '') {
                http_response_code(422);
                echo json_encode(['verified' => false, 'success' => false, 'error' => 'request_id and code are required.']);
                exit;
            }

            $res = wacm_verify($requestId, $code);
            http_response_code(wacm_http_status($res['http_code'] ?? 200));
            echo json_encode($res);
            break;

        case 'status':
            if ($method !== 'GET' && $method !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'error' => 'Method not allowed. Use GET or POST.']);
                exit;
            }
            $requestId = trim((string) ($input['request_id'] ?? ''));
            if ($requestId === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'request_id is required.']);
                exit;
            }

            $res = wacm_status($requestId);
            http_response_code(wacm_http_status($res['http_code'] ?? 200));
            echo json_encode($res);
            break;

        case 'resend':
            if ($method !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'error' => 'Method not allowed. Use POST for resend action.']);
                exit;
            }
            $requestId = trim((string) ($input['request_id'] ?? ''));
            if ($requestId === '') {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'request_id is required.']);
                exit;
            }

            $res = wacm_resend($requestId);
            http_response_code(wacm_http_status($res['http_code'] ?? 200));
            echo json_encode($res);
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Unknown or missing action. Valid actions: config, request, verify, status, resend',
            ]);
            break;
    }
} catch (\Throwable $e) {
    $isDebug = defined('WACM_DEBUG') && WACM_DEBUG;
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $isDebug ? ('Internal server error: ' . $e->getMessage()) : 'Internal server error.',
    ]);
}
