# Create Order

Orders are created using the `createOrder()` method. The SDK defaults to `skipPreview: true` and `agreement: true`, so orders are created immediately without a preview step.

**Endpoint:** `POST public/exchanger/order/create`

## Parameters

```php
$order = $api->createOrder([
    'routeId'     => '...',          // Required — from getRoutes()
    'amount'      => '10',           // Required — exchange amount
    'toValues'    => [...],          // Destination fields
    'fromValues'  => new stdClass(), // Source fields (empty if not needed)
    'routeValues' => [...],          // Route-level fields
    'agreement'   => true,           // Default: true
    'skipPreview' => true,           // Default: true
    'lang'        => 'en',           // Default: "en"
]);
```

### Parameter Formats

The field formats differ between parameter types:

```php
// toValues and fromValues — array of {key, value} objects
'toValues' => [
    ['key' => 'email',  'value' => 'user@example.com'],
    ['key' => 'wallet', 'value' => '0xabc...'],
]

// routeValues — array of {_id, value} objects (uses MongoDB _id from route.fields[])
'routeValues' => [
    ['_id' => '68a6c2fd3bfd746eac192f20', 'value' => 'API order'],
]

// fromValues — empty stdClass when no source fields are required
'fromValues' => new stdClass()  // Serializes to {} in JSON
```

> **Important:** When `skipPreview` is `true`, the `email` field in `toValues` is **required**. This email identifies the registered user whose internal wallet should be credited.

### Response

A successful `createOrder()` returns the order object:

```json
{
  "uid": 1668,
  "rid": "Z8H2VV256I1",
  "secret": "MEXiZUccrpzYEODwR4QAwhw8",
  "route": {
    "from": { "name": "TAPI ERC20", "symbol": "TAPI" },
    "to":   { "name": "TAPI Wallet", "symbol": "TAPI" }
  },
  "inAmount": "10",
  "outAmount": "8.95"
}
```

| Field | Description |
|-------|-------------|
| `uid` | Numeric order ID |
| `rid` | Human-readable order reference (alphanumeric) |
| `secret` | Order secret — needed for `getOrder()` and status polling |
| `inAmount` | Amount the user must send |
| `outAmount` | Amount the user will receive (after fees) |

> **Store `uid` and `secret`** — you will need them for all subsequent order operations.

---

## Deposit Flow

**Use case:** User deposits cryptocurrency into the platform. The system generates a deposit address.

```mermaid
flowchart LR
    create["createOrder()"] --> getOrder["getOrder()"]
    getOrder --> address[Get deposit address]
    address --> userPays[User sends crypto]
    userPays --> confirm[System confirms payment]
    confirm --> done[Order: done]
```

### Example

```php
$order = $api->createOrder([
    'routeId' => '69b1312318bf5aba3d98e1ed',  // TAPI ERC20 -> TAPI Wallet
    'amount'  => '10',
    'toValues' => [
        ['key' => 'email', 'value' => 'user@example.com'],
    ],
    'routeValues' => [
        ['_id' => '68a6c2fd3bfd746eac192f20', 'value' => 'Deposit via API'],
    ],
]);

echo "Order UID: " . $order['uid'] . PHP_EOL;
echo "Secret:    " . $order['secret'] . PHP_EOL;

// Retrieve full order details including deposit address
$details = $api->getOrder((string) $order['uid'], $order['secret']);

$address  = BlinkBitAPI::getDepositAddress($details);
$confirms = BlinkBitAPI::getRequiredConfirmations($details);

echo "Deposit to: {$address}" . PHP_EOL;
echo "Confirmations needed: {$confirms}" . PHP_EOL;
```

### Extracting the Deposit Address

The deposit address is nested deep in the order response:

```
order.route.from.paymentDetails.merchant.data.merchantData.walletAddr
```

Use the static helper instead of navigating manually:

```php
$address = BlinkBitAPI::getDepositAddress($order);
// Returns: "0xa1430858f8b9e21f973d9be60a81757f21f293dc"

$confirmations = BlinkBitAPI::getRequiredConfirmations($order);
// Returns: 7
```

### Important: Email Identifies the Wallet Owner

For deposit routes to an internal wallet, the `email` in `toValues` is **not** just for notifications. It **identifies the registered user** whose internal wallet should be credited with the deposited funds.

The user **must** be registered in the system with this email address.

---

## Withdrawal Flow

**Use case:** User withdraws cryptocurrency from the platform to an external wallet address.

> **Important:** Withdrawals from internal wallet require **user confirmation**. The API creates the order, but the user must visit the payment page and click "Pay from my wallet" to authorize the debit. This cannot be automated via API.

```mermaid
flowchart LR
    create["createOrder()"] --> redirect[Redirect user to payment page]
    redirect --> confirm["User clicks 'Pay from my wallet'"]
    confirm --> process[System processes]
    process --> payout[System sends crypto]
    payout --> done[Order: done]
```

### Example

```php
$order = $api->createOrder([
    'routeId' => '689069a362775b59dd0ddf15',  // USDT Wallet -> USDT ERC20
    'amount'  => '10',
    'toValues' => [
        ['key' => 'email',  'value' => 'user@example.com'],
        ['key' => 'wallet', 'value' => '0x742d35Cc6634C0532925a3b844Bc9e7595f2bD18'],
    ],
    'routeValues' => [
        ['_id' => '68a6c2fd3bfd746eac192f20', 'value' => 'Withdrawal via API'],
    ],
]);

echo "Withdrawal order created: " . $order['uid'] . PHP_EOL;

// Generate the payment URL and redirect the user
$paymentUrl = $api->getPaymentUrl($order['uid'], $order['secret']);
echo "Redirect user to: {$paymentUrl}" . PHP_EOL;
// e.g. https://www.blinkbit.co/en/payment/1680/MEXiZUccrpzYEODwR4QAwhw8

// After the user confirms payment, poll or listen for webhook:
// waitPayment → inProgress → inProgressPayout → done
```

### Withdrawal Integration Flow

1. **Create order** via `createOrder()` — returns `uid` and `secret`
2. **Redirect user** to `getPaymentUrl($uid, $secret)` — the payment page
3. **User authorizes** the wallet debit by clicking "Pay from my wallet"
4. **Listen for status** via webhook or polling — order transitions through `inProgress` → `done`

### URL Helpers

```php
// Payment page — user confirms and pays here
$paymentUrl = $api->getPaymentUrl($order['uid'], $order['secret']);

// Order status page — read-only view of the order
$orderUrl = $api->getOrderUrl($order['uid'], $order['secret']);
```

For withdrawals:
- `toValues` must include the **payout wallet address** (the `wallet` field from `to.fields[]`)
- `toValues` must include the **user email** (identifies whose wallet to debit)
- `fromValues` remains empty (`stdClass`) since funds come from the internal wallet
- User **must** be logged in and visit the payment page to authorize the withdrawal

---

## Skip Preview

By default, the SDK sets `skipPreview: true`. This creates the order immediately in `waitPayment` status, bypassing the preview/confirmation step.

| skipPreview | Behavior |
|-------------|----------|
| `true` | Order created directly — all required fields must be provided upfront |
| `false` | Order created in `preview` status — user must confirm via `updateOrderStatus()` |

If you use `skipPreview: false`:

```php
// Create preview order
$order = $api->createOrder([
    'routeId'     => '...',
    'amount'      => '10',
    'skipPreview' => false,
    // toValues not required at this stage
]);

// User reviews order, then confirms:
$api->updateOrderStatus(
    (string) $order['uid'],
    $order['secret'],
    'confirmed'
);
```

## Error Handling

```php
try {
    $order = $api->createOrder([...]);
} catch (BlinkBitAPIException $e) {
    // Common errors:
    // - "Param toValues is required Array: email"
    // - "Param routeValues is required Array: 68a6c2..."
    // - "Route not found"
    echo $e->getMessage() . PHP_EOL;
    print_r($e->getErrorData());
}
```

## Next Steps

- [Track order status and polling](order-status.md)
- [Set up webhooks for real-time updates](webhooks.md)
