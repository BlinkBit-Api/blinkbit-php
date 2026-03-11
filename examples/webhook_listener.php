<?php
/**
 * IPN/Webhook Listener
 *
 * Receives order status change notifications from BlinkBit.
 * This is the PRIMARY mechanism for status updates (polling is fallback only).
 *
 * Setup:
 *   1. Deploy this file on a publicly accessible server
 *   2. Pass the URL as ipnUrl when creating an order
 *   3. Set ipnSecret in the order for hash verification
 *
 * Local testing:
 *   php -S 0.0.0.0:8080 webhook_listener.php
 *   (use a tunnel like ngrok: ngrok http 8080)
 */

$logFile   = __DIR__ . '/../output/webhook_log.txt';
$ipnSecret = '__YOUR_IPN_SECRET__';

$method     = $_SERVER['REQUEST_METHOD'];
$requestUri = $_SERVER['REQUEST_URI'];
$timestamp  = date('Y-m-d H:i:s');
$rawBody    = file_get_contents('php://input');
$headers    = getallheaders();

$logEntry = str_repeat('=', 60) . PHP_EOL;
$logEntry .= "[{$timestamp}] {$method} {$requestUri}" . PHP_EOL;
$logEntry .= "Remote IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . PHP_EOL;
$logEntry .= str_repeat('-', 40) . PHP_EOL;

$logEntry .= "HEADERS:" . PHP_EOL;
foreach ($headers as $key => $value) {
    $logEntry .= "  {$key}: {$value}" . PHP_EOL;
}

$logEntry .= PHP_EOL . "BODY:" . PHP_EOL;
$logEntry .= $rawBody . PHP_EOL;

$body = json_decode($rawBody, true);
if ($body !== null) {
    $logEntry .= PHP_EOL . "PARSED JSON:" . PHP_EOL;
    $logEntry .= json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
}

if ($ipnSecret !== '__YOUR_IPN_SECRET__' && !empty($ipnSecret)) {
    $receivedHash = $headers['X-IPN-Hash'] ?? $headers['x-ipn-hash'] ?? $headers['hash'] ?? '';
    $logEntry .= PHP_EOL . "IPN VERIFICATION:" . PHP_EOL;
    $logEntry .= "  Received hash: {$receivedHash}" . PHP_EOL;

    if (!empty($receivedHash)) {
        $expectedHash = hash('sha256', $rawBody . $ipnSecret);
        $logEntry .= "  Expected hash: {$expectedHash}" . PHP_EOL;
        $logEntry .= "  Valid: " . ($receivedHash === $expectedHash ? 'YES' : 'NO') . PHP_EOL;
    } else {
        $logEntry .= "  No hash header received" . PHP_EOL;
    }
}

$logEntry .= str_repeat('=', 60) . PHP_EOL . PHP_EOL;

if (!is_dir(__DIR__ . '/../output')) {
    mkdir(__DIR__ . '/../output', 0755, true);
}
file_put_contents($logFile, $logEntry, FILE_APPEND);

if ($body !== null) {
    $webhookFile = __DIR__ . '/../output/webhook_' . date('Ymd_His') . '_' . uniqid() . '.json';
    file_put_contents($webhookFile, json_encode([
        'timestamp' => $timestamp,
        'method'    => $method,
        'headers'   => $headers,
        'body'      => $body,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

header('Content-Type: application/json');
http_response_code(200);
echo json_encode(['status' => 'ok', 'received' => $timestamp]);
