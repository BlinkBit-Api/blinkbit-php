<?php
/**
 * Example 2: Create an exchange order.
 *
 * Demonstrates:
 *   - createOrder($params)  — create order with skipPreview
 *
 * Two main flows:
 *   DEPOSIT (to internal wallet — email in toValues credits the user):
 *     - crypto: from=blockchain, to=Wallet — user pays to a generated deposit address
 *     - card:   from=Visa/MC etc., to=Wallet — user pays via payment URL (getPaymentUrl)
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
 * When skipPreview=false, order starts as "preview" — confirm via updateOrderStatus(..., 'waitPayment').
 */

require_once __DIR__ . '/../src/BlinkBitAPI.php';
$config = require __DIR__ . '/../config.php';

$api = new BlinkBitAPI($config['apiUrl'], $config['apiKey'], $config['apiSecret']);

echo "=== Example 2: Create order ===" . PHP_EOL;
echo str_repeat('=', 60) . PHP_EOL;

// Select scenario: 'deposit' or 'withdrawal'
// For deposit: 'crypto' (on-chain) or 'card' (Visa/MC -> internal wallet)
$scenario     = 'deposit';
$depositType  = 'card';
$skipPreview  = true;

// buyer_info test: true = przekaż dane do UniPayment (test pre-fill), false = bez danych (puste pola)
$withBuyerInfo = true;

switch ($scenario) {

    case 'deposit':
        if ($depositType === 'card') {
            $routeId = '6a0b0e556a17156002e60549';
            $amount  = '10.86';
            $routeLabel = 'Visa/MasterCard (USD) -> USD Coin Wallet (USDC)';
            $expected   = 'pay via payment URL; USDC credited to user email wallet';
        } else {
            $routeId = '69b1312318bf5aba3d98e1ed';
            $amount  = '10';
            $routeLabel = 'TAPI (ERC20) -> TAPI (Wallet)';
            $expected   = 'system generates on-chain deposit address';
        }
        $params = [
            'routeId'     => $routeId,
            'amount'      => $amount,
            'toValues'    => [
                ['key' => 'email', 'value' => 'test1@gmail.com'],
            ],
            'routeValues' => [
                ['_id' => '68a6c2fd3bfd746eac192f20', 'value' => 'API test deposit'],
            ],
            ...($withBuyerInfo ? [
                'extraData' => [
                    'buyer_info' => [
                        'name'     => 'Jan Kowalski',
                        'email'    => 'test1@gmail.com',
                        'phone'    => '+48123456789',
                        'address1' => 'ul. Testowa 1',
                        'city'     => 'Warszawa',
                        'state'    => 'Mazowieckie',
                        'country'  => 'PL',
                        'zip_code' => '00-001',
                    ],
                ],
            ] : []),
        ];
        echo "Scenario:  DEPOSIT ({$depositType})" . PHP_EOL;
        echo "Route:     {$routeLabel}" . PHP_EOL;
        echo "Expected:  {$expected}" . PHP_EOL;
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
        echo "Scenario:  WITHDRAWAL" . PHP_EOL;
        echo "Route:     TAPI (Wallet) -> TAPI (ERC20)" . PHP_EOL;
        echo "Expected:  system pays out to provided address" . PHP_EOL;
        break;

    default:
        echo "Unknown scenario: {$scenario}" . PHP_EOL;
        exit(1);
}

$params['skipPreview'] = $skipPreview;

echo "Route ID:     {$routeId}" . PHP_EOL;
echo "Amount:       {$params['amount']}" . PHP_EOL;
echo "skipPreview:  " . ($skipPreview ? 'true' : 'false') . PHP_EOL;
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
    echo "  Status:       " . ($order['status'] ?? '?') . PHP_EOL;
    echo PHP_EOL;

    if (!$skipPreview) {
        echo "Confirming preview order (updateOrderStatus -> waitPayment)..." . PHP_EOL;
        $order  = $api->updateOrderStatus((string) $uid, $secret, 'waitPayment');
        $status = $order['status'] ?? ($order['order']['status'] ?? '?');
        echo "  Status after confirm: {$status}" . PHP_EOL . PHP_EOL;
    }

    @mkdir(__DIR__ . '/../output', 0755, true);
    file_put_contents(__DIR__ . '/../output/last_order.json', json_encode([
        'orderUID'     => $uid,
        'orderSecret'  => $secret,
        'scenario'     => $scenario,
        'depositType'  => $scenario === 'deposit' ? ($depositType ?? null) : null,
        'skipPreview'  => $skipPreview,
        'routeId'      => $routeId,
        'createdAt'    => date('Y-m-d H:i:s'),
        'fullResponse' => $order,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo "Saved to output/last_order.json" . PHP_EOL;

    if ($scenario === 'deposit') {
        $address = BlinkBitAPI::getDepositAddress($order);
        if ($address) {
            echo PHP_EOL . "  DEPOSIT ADDRESS: {$address}" . PHP_EOL;
        } else {
            $paymentUrl = $api->getPaymentUrl($uid, $secret);
            echo PHP_EOL;
            echo "  CARD DEPOSIT: pay here (no on-chain address for this route):" . PHP_EOL;
            echo "  {$paymentUrl}" . PHP_EOL;
        }
        echo PHP_EOL;
    }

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

    if ($scenario === 'deposit' && ($depositType ?? '') === 'card') {
        echo ">> After card payment: php examples/4_poll_status.php" . PHP_EOL;
    } else {
        echo ">> Next: php examples/3_get_order.php" . PHP_EOL;
        echo ">> Then: php examples/4_poll_status.php" . PHP_EOL;
    }

} catch (BlinkBitAPIException $e) {
    echo "API error: " . $e->getMessage() . PHP_EOL;
    echo json_encode($e->getErrorData(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . PHP_EOL;
}
