<?php
/**
 * IPN/Webhook Listener
 *
 * Receives order status change notifications from BlinkBit.
 * This is the PRIMARY mechanism for status updates (polling is fallback only).
 *
 * IPN format: application/x-www-form-urlencoded
 * Signature:  hash field in body (see docs/webhooks.md)
 *
 * Setup:
 *   1. Deploy this file on a publicly accessible server
 *   2. Set $ipnSecret to the same value you pass in createOrder()
 *   3. Pass this URL as ipnUrl when creating an order
 *
 * Local testing:
 *   php -S 0.0.0.0:8080 webhook_listener.php
 *   (use a tunnel like ngrok: ngrok http 8080)
 */

require_once __DIR__ . '/../src/BlinkBitAPI.php';

$logFile   = __DIR__ . '/../output/webhook_log.txt';
$ipnSecret = '__YOUR_IPN_SECRET__';

$method     = $_SERVER['REQUEST_METHOD'];
$requestUri = $_SERVER['REQUEST_URI'];
$timestamp  = date('Y-m-d H:i:s');
$rawBody    = file_get_contents('php://input');
$headers    = function_exists('getallheaders') ? getallheaders() : [];
$params     = BlinkBitAPI::parseIpnPayload($rawBody);

$logEntry = str_repeat('=', 60) . PHP_EOL;
$logEntry .= "[{$timestamp}] {$method} {$requestUri}" . PHP_EOL;
$logEntry .= 'Remote IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . PHP_EOL;
$logEntry .= str_repeat('-', 40) . PHP_EOL;

$logEntry .= 'HEADERS:' . PHP_EOL;
foreach ($headers as $key => $value) {
    $logEntry .= "  {$key}: {$value}" . PHP_EOL;
}

$logEntry .= PHP_EOL . 'BODY:' . PHP_EOL;
$logEntry .= $rawBody . PHP_EOL;

if ($params !== []) {
    $logEntry .= PHP_EOL . 'PARSED IPN:' . PHP_EOL;
    $logEntry .= json_encode($params, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}

$signatureValid = null;
if ($ipnSecret !== '__YOUR_IPN_SECRET__' && $ipnSecret !== '') {
    $receivedHash = (string) ($params['hash'] ?? '');
    $logEntry .= PHP_EOL . 'IPN VERIFICATION:' . PHP_EOL;
    $logEntry .= "  Received hash: {$receivedHash}" . PHP_EOL;

    if ($receivedHash !== '') {
        try {
            $expectedHash   = BlinkBitAPI::computeIpnHash($params, $ipnSecret);
            $signatureValid   = BlinkBitAPI::verifyIpnSignature($params, $ipnSecret);
            $logEntry        .= "  Expected hash: {$expectedHash}" . PHP_EOL;
            $logEntry        .= '  Valid: ' . ($signatureValid ? 'YES' : 'NO') . PHP_EOL;
        } catch (InvalidArgumentException $e) {
            $signatureValid = false;
            $logEntry      .= '  Valid: NO (' . $e->getMessage() . ')' . PHP_EOL;
        }
    } else {
        $signatureValid = false;
        $logEntry      .= '  No hash field in body' . PHP_EOL;
    }
}

$logEntry .= str_repeat('=', 60) . PHP_EOL . PHP_EOL;

if (!is_dir(__DIR__ . '/../output')) {
    mkdir(__DIR__ . '/../output', 0755, true);
}
file_put_contents($logFile, $logEntry, FILE_APPEND);

if ($params !== []) {
    $webhookFile = __DIR__ . '/../output/webhook_' . date('Ymd_His') . '_' . uniqid() . '.json';
    file_put_contents($webhookFile, json_encode([
        'timestamp'      => $timestamp,
        'method'         => $method,
        'headers'        => $headers,
        'params'         => $params,
        'signatureValid' => $signatureValid,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

header('Content-Type: application/json');

if ($signatureValid === false) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid signature']);
    exit;
}

http_response_code(200);
echo json_encode(['status' => 'ok', 'received' => $timestamp]);
