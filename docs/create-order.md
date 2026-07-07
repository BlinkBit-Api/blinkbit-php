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

**Use case:** User withdraws cryptocurrency from the platform to an external wallet address. Fully automated via API.

```mermaid
flowchart LR
    create["createOrder()"] --> confirm["confirmWalletPayment(_id)"]
    confirm --> process[System processes]
    process --> payout[System sends crypto]
    payout --> done[Order: done]
```

### Example

```php
// Step 1: Create withdrawal order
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

echo "Order created: " . $order['uid'] . PHP_EOL;

// Step 2: Confirm wallet payment (triggers internal wallet debit)
$result = $api->confirmWalletPayment($order['_id']);
echo $result['message'] . PHP_EOL;
// "Init payment we start check payment, it can take few minutes."

// Step 3: Poll or listen for webhook
// waitPayment → inProgress → inProgressPayout → done
```

### Withdrawal Integration Flow

1. **Create order** via `createOrder()` — returns `uid`, `secret`, and `_id`
2. **Confirm payment** via `confirmWalletPayment($order['_id'])` — triggers wallet debit
3. **Listen for status** via webhook or polling — order transitions through `inProgress` → `done`

> **Note:** The `_id` field (MongoDB ObjectId) is required for `confirmWalletPayment()`. It is returned in the `createOrder()` response alongside `uid` and `secret`.

### Alternative: User Confirmation via UI

If you prefer the user to confirm manually (e.g. for additional security), you can redirect them to the payment page instead of calling `confirmWalletPayment()`:

```php
$paymentUrl = $api->getPaymentUrl($order['uid'], $order['secret']);
// User visits this URL and clicks "Pay from my wallet"
```

For withdrawals:
- `toValues` must include the **payout wallet address** (the `wallet` field from `to.fields[]`)
- `toValues` must include the **user email** (identifies whose wallet to debit)
- `fromValues` remains empty (`stdClass`) since funds come from the internal wallet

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

// User reviews order, then confirms (preview -> waitPayment):
$api->updateOrderStatus(
    (string) $order['uid'],
    $order['secret'],
    'waitPayment'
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
