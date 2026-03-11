<?php
/**
 * Example 2: Create an exchange order.
 *
 * Demonstrates:
 *   - createOrder($params)  — create order with skipPreview
 *
 * Two main flows:
 *   DEPOSIT:
 *     from=blockchain, to=Wallet
 *     System generates a deposit address. User sends crypto to it.
 *     The "email" in toValues identifies the registered user whose
 *     internal wallet should be credited.
 *
 *   WITHDRAWAL:
 *     from=Wallet, to=blockchain
 *     User provides a destination address. System pays out.
 *
 * Parameter formats:
 *   toValues:    [{"key": "fieldName", "value": "..."}]
 *   fromValues:  same format, or empty stdClass when not required
 *   routeValues: [{"_id": "mongoObjectId", "value": "..."}]  (from route.fields[])
 *
 * When skipPreview=true, the "email" field in toValues is REQUIRED.
 */

require_once __DIR__ . '/../src/BlinkBitAPI.php';
$config = require __DIR__ . '/../config.php';

$api = new BlinkBitAPI($config['apiUrl'], $config['apiKey'], $config['apiSecret']);

echo "=== Example 2: Create order ===" . PHP_EOL;
echo str_repeat('=', 60) . PHP_EOL;

// Select scenario: 'deposit' or 'withdrawal'
$scenario = 'deposit';

switch ($scenario) {

    case 'deposit':  
        $routeId = '69b1312318bf5aba3d98e1ed';
        $params  = [
            'routeId'     => $routeId,
            'amount'      => '10',
            'toValues'    => [
                ['key' => 'email', 'value' => 'test1@gmail.com'],
            ],
            'routeValues' => [
                ['_id' => '68a6c2fd3bfd746eac192f20', 'value' => 'API test deposit'],
            ],
        ];
        echo "Scenario:  DEPOSIT (skipPreview=true)" . PHP_EOL;
        echo "Route:     TAPI (ERC20) -> TAPI (Wallet)" . PHP_EOL;
        echo "Expected:  system generates deposit address" . PHP_EOL;
        break;

    case 'withdrawal':
        $routeId = '69b16c658fa326b976e60e9c';
        $params  = [
            'routeId'     => $routeId,
            'amount'      => '10',
            'toValues'    => [
                ['key' => 'email',  'value' => 'test1@gmail.com'],
                ['key' => '68a714dce58f2c1523edbcf5', 'value' => '0xcabce0025c45ad50f5cc94ae88cc82c98f033086'],
            ],
            'routeValues' => [
                ['_id' => '68a6c2fd3bfd746eac192f20', 'value' => 'API test withdrawal'],
            ],
        ];
        echo "Scenario:  WITHDRAWAL (skipPreview=true)" . PHP_EOL;
        echo "Route:     TAPI (Wallet) -> TAPI (ERC20)" . PHP_EOL;
        echo "Expected:  system pays out to provided address" . PHP_EOL;
        break;

    default:
        echo "Unknown scenario: {$scenario}" . PHP_EOL;
        exit(1);
}

echo "Route ID:  {$routeId}" . PHP_EOL;
echo "Amount:    {$params['amount']}" . PHP_EOL;
echo str_repeat('-', 60) . PHP_EOL . PHP_EOL;

try {
    $order = $api->createOrder($params);

    echo "*** SUCCESS — Order created ***" . PHP_EOL . PHP_EOL;
    echo json_encode($order, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL . PHP_EOL;

    $uid    = $order['uid']    ?? 'N/A';
    $rid    = $order['rid']    ?? 'N/A';
    $secret = $order['secret'] ?? 'N/A';

    echo "  Order UID:    {$uid}" . PHP_EOL;
    echo "  Order RID:    {$rid}" . PHP_EOL;
    echo "  Order Secret: {$secret}" . PHP_EOL;
    echo PHP_EOL;

    @mkdir(__DIR__ . '/../output', 0755, true);
    file_put_contents(__DIR__ . '/../output/last_order.json', json_encode([
        'orderUID'     => $uid,
        'orderSecret'  => $secret,
        'scenario'     => $scenario,
        'routeId'      => $routeId,
        'createdAt'    => date('Y-m-d H:i:s'),
        'fullResponse' => $order,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo "Saved to output/last_order.json" . PHP_EOL;

    if ($scenario === 'withdrawal') {
        $mongoId = $order['_id'] ?? null;
        if ($mongoId) {
            echo PHP_EOL . "Confirming wallet payment (_id: {$mongoId})..." . PHP_EOL;
            try {
                $confirmResult = $api->confirmWalletPayment($mongoId);
                echo "  OK: " . ($confirmResult['message'] ?? 'confirmed') . PHP_EOL;
            } catch (BlinkBitAPIException $e) {
                echo "  Confirm error: " . $e->getMessage() . PHP_EOL;
            }
        } else {
            $paymentUrl = $api->getPaymentUrl($uid, $secret);
            echo PHP_EOL;
            echo "  WITHDRAWAL: confirm manually at:" . PHP_EOL;
            echo "  {$paymentUrl}" . PHP_EOL;
        }
        echo PHP_EOL;
    }

    echo ">> Next: php examples/3_get_order.php    (check deposit address)" . PHP_EOL;
    echo ">> Then: php examples/4_poll_status.php   (poll until final status)" . PHP_EOL;

} catch (BlinkBitAPIException $e) {
    echo "API error: " . $e->getMessage() . PHP_EOL;
    echo json_encode($e->getErrorData(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . PHP_EOL;
}
