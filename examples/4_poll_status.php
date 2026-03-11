<?php
/**
 * Example 3: Poll order status (fallback mechanism).
 *
 * Demonstrates:
 *   - getOrder($uid, $secret)              — repeated polling
 *   - BlinkBitAPI::isFinalStatus($status) — check for terminal state
 *   - BlinkBitAPI::getDepositAddress()     — extract address from order
 *
 * IPN/webhook (webhook_listener.php) is the PRIMARY mechanism for status updates.
 * This polling script is a FALLBACK for cases when IPN is not received.
 *
 * Strategy:
 *   - Poll every 30 seconds
 *   - Max duration adapts to order expiresAt (default: 30 min)
 *   - Stop immediately on final status
 *
 * Terminal statuses: done, returned, deleted
 * Error statuses (not terminal, awaiting resolution): errorPayment, errorPayout
 */

require_once __DIR__ . '/../src/BlinkBitAPI.php';
$config = require __DIR__ . '/../config.php';

$api = new BlinkBitAPI($config['apiUrl'], $config['apiKey'], $config['apiSecret']);

echo "=== Example 3: Poll order status (fallback) ===" . PHP_EOL;
echo str_repeat('=', 60) . PHP_EOL;

$orderFile = __DIR__ . '/../output/last_order.json';
if (!file_exists($orderFile)) {
    echo "Error: output/last_order.json not found. Run examples/2_create_order.php first." . PHP_EOL;
    exit(1);
}

$orderRef    = json_decode(file_get_contents($orderFile), true);
$orderUID    = $orderRef['orderUID'] ?? '';
$orderSecret = $orderRef['orderSecret'] ?? '';

echo "Order UID:    {$orderUID}" . PHP_EOL;
echo "Order Secret: {$orderSecret}" . PHP_EOL;
echo str_repeat('-', 60) . PHP_EOL;

$pollInterval = 30;
$maxDuration  = 30 * 60;
$maxAttempts  = (int) ceil($maxDuration / $pollInterval);

// Initial check
echo PHP_EOL . "[Initial status check]" . PHP_EOL;

try {
    $order = $api->getOrder((string) $orderUID, $orderSecret);
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . PHP_EOL;
    exit(1);
}

$status  = $order['status'] ?? 'unknown';
$address = BlinkBitAPI::getDepositAddress($order);

echo "  Status:   {$status}" . PHP_EOL;
echo "  Amount:   " . ($order['inAmount'] ?? '?') . " " . ($order['route']['from']['symbol'] ?? '?')
   . " -> " . ($order['outAmount'] ?? '?') . " " . ($order['route']['to']['symbol'] ?? '?') . PHP_EOL;
echo "  Expires:  " . ($order['expiresAt'] ?? 'N/A') . PHP_EOL;
if ($address) {
    echo "  Address:  {$address}" . PHP_EOL;
}

if (BlinkBitAPI::isFinalStatus($status)) {
    echo PHP_EOL . "=== Order already in final status: {$status} ===" . PHP_EOL;
    exit(0);
}

// Adjust max attempts to order expiration
$expiresAt = $order['expiresAt'] ?? null;
if ($expiresAt) {
    $remaining = strtotime($expiresAt) - time();
    if ($remaining > 0) {
        $maxAttempts = (int) ceil($remaining / $pollInterval) + 2;
        echo PHP_EOL . "  Adjusted to expiration: ~" . round($remaining / 60, 1) . " min" . PHP_EOL;
    }
}

echo PHP_EOL . str_repeat('-', 60) . PHP_EOL;
echo "Polling every {$pollInterval}s (max {$maxAttempts} attempts)" . PHP_EOL;
echo "IPN/webhook is the primary channel — this is fallback only" . PHP_EOL;
echo "(Ctrl+C to stop)" . PHP_EOL;
echo str_repeat('-', 60) . PHP_EOL;

$attempt    = 0;
$lastStatus = $status;
$startTime  = time();

while ($attempt < $maxAttempts) {
    $attempt++;
    sleep($pollInterval);

    $elapsed = round((time() - $startTime) / 60, 1);
    echo "[" . date('H:i:s') . "] #{$attempt} ({$elapsed}min) ... ";

    try {
        $order  = $api->getOrder((string) $orderUID, $orderSecret);
        $status = $order['status'] ?? 'unknown';
        echo "Status: {$status}";

        if ($status !== $lastStatus) {
            echo "  <<< CHANGED from '{$lastStatus}'";
            $lastStatus = $status;

            @mkdir(__DIR__ . '/../output', 0755, true);
            file_put_contents(
                __DIR__ . "/../output/order_status_{$status}.json",
                json_encode($order, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        echo PHP_EOL;

        if (BlinkBitAPI::isFinalStatus($status)) {
            echo PHP_EOL . "=== ORDER COMPLETED: {$status} ===" . PHP_EOL;
            break;
        }

    } catch (Exception $e) {
        echo "Exception: " . $e->getMessage() . PHP_EOL;
    }
}

if ($attempt >= $maxAttempts) {
    $elapsed = round((time() - $startTime) / 60, 1);
    echo PHP_EOL . "=== Polling ended (timeout after {$elapsed} min) ===" . PHP_EOL;
    echo "Last status: {$lastStatus}" . PHP_EOL;
}

@mkdir(__DIR__ . '/../output', 0755, true);
file_put_contents(__DIR__ . '/../output/final_order_state.json', json_encode($order ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo "Saved: output/final_order_state.json" . PHP_EOL;
