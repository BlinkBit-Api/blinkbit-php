<?php
/**
 * Example 2b: Retrieve order details (deposit address, status, expiration).
 *
 * Demonstrates:
 *   - getOrder($uid, $secret)
 *   - BlinkBitAPI::getDepositAddress($order)
 *   - BlinkBitAPI::getRequiredConfirmations($order)
 */

require_once __DIR__ . '/../src/BlinkBitAPI.php';
$config = require __DIR__ . '/../config.php';

$api = new BlinkBitAPI($config['apiUrl'], $config['apiKey'], $config['apiSecret']);

echo "=== Example 2b: Get order details ===" . PHP_EOL;
echo str_repeat('=', 60) . PHP_EOL;

$orderFile = __DIR__ . '/../output/last_order.json';
if (!file_exists($orderFile)) {
    echo "Error: output/last_order.json not found. Run examples/2_create_order.php first." . PHP_EOL;
    exit(1);
}

$orderRef = json_decode(file_get_contents($orderFile), true);
$full     = $orderRef['fullResponse'] ?? [];
$uid      = $full['uid'] ?? '';
$rid      = $full['rid'] ?? '';
$secret   = $full['secret'] ?? '';

echo "Order UID:  {$uid}" . PHP_EOL;
echo "Order RID:  {$rid}" . PHP_EOL;
echo "Secret:     {$secret}" . PHP_EOL;
echo str_repeat('-', 60) . PHP_EOL . PHP_EOL;

// Try uid first, fall back to rid
$order     = null;
$usedUID   = null;
$variants  = [$uid, $rid];

foreach ($variants as $tryUID) {
    if (empty($tryUID)) continue;
    echo "Trying orderUID={$tryUID}... ";
    try {
        $order   = $api->getOrder((string) $tryUID, $secret);
        $usedUID = $tryUID;
        echo "OK" . PHP_EOL;
        break;
    } catch (BlinkBitAPIException $e) {
        echo "failed: " . $e->getMessage() . PHP_EOL;
    }
}

if (!$order) {
    echo PHP_EOL . "Failed to retrieve order." . PHP_EOL;
    exit(1);
}

// Update stored UID if needed
if ($usedUID && $usedUID !== $orderRef['orderUID']) {
    $orderRef['orderUID'] = $usedUID;
    file_put_contents($orderFile, json_encode($orderRef, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

$status     = $order['status'] ?? 'unknown';
$inAmount   = $order['inAmount'] ?? '?';
$outAmount  = $order['outAmount'] ?? '?';
$fromSymbol = $order['route']['from']['symbol'] ?? '?';
$toSymbol   = $order['route']['to']['symbol'] ?? '?';
$expiresAt  = $order['expiresAt'] ?? 'N/A';
$address    = BlinkBitAPI::getDepositAddress($order);
$confirms   = BlinkBitAPI::getRequiredConfirmations($order);

echo PHP_EOL . "=== ORDER DETAILS ===" . PHP_EOL;
echo "  Status:       {$status}" . PHP_EOL;
echo "  Amount IN:    {$inAmount} {$fromSymbol}" . PHP_EOL;
echo "  Amount OUT:   {$outAmount} {$toSymbol}" . PHP_EOL;
echo "  Expires at:   {$expiresAt}" . PHP_EOL;

if ($address) {
    echo PHP_EOL;
    echo "  *** DEPOSIT ADDRESS:      {$address}" . PHP_EOL;
    echo "  *** CONFIRMATIONS NEEDED: {$confirms}" . PHP_EOL;
}

echo PHP_EOL;
@mkdir(__DIR__ . '/../output', 0755, true);
file_put_contents(__DIR__ . '/../output/order_details.json', json_encode($order, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo "Saved: output/order_details.json" . PHP_EOL;
