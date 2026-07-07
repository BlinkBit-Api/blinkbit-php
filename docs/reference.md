# SDK Reference

Complete reference for all public methods in the `BlinkBitAPI` class.

## Constructor

```php
new BlinkBitAPI(string $apiUrl, string $apiKey, string $apiSecret)
```

| Parameter | Type | Description |
|-----------|------|-------------|
| `$apiUrl` | `string` | Base API URL (e.g. `https://your-domain.com/service/api/v1/`) |
| `$apiKey` | `string` | API key (starts with `EX_`) |
| `$apiSecret` | `string` | API secret (hex string) |

**Throws:** `InvalidArgumentException` if any parameter is empty.

```php
$api = new BlinkBitAPI(
    'https://your-domain.com/service/api/v1/',
    'EX_YOUR_API_KEY',
    'your_api_secret'
);
```

---

## Routes

### getRoutes()

```php
public function getRoutes(): array
```

Fetch all available exchange routes.

**Endpoint:** `GET public/exchanger/route/get`

**Returns:** Array of route objects containing:
- `routeId` — unique route identifier
- `from` / `to` — asset info (name, symbol, min, max)
- `rate` — exchange rate and fees
- `isAutoPayout` — automatic payout flag

**Throws:** `BlinkBitAPIException`

```php
$routes = $api->getRoutes();

foreach ($routes as $route) {
    echo $route['routeId'] . ': '
       . $route['from']['name'] . ' -> ' . $route['to']['name']
       . PHP_EOL;
}
```

---

### getRoute()

```php
public function getRoute(string $routeId): array
```

Get single route details including required form fields.

**Endpoint:** `GET public/exchanger/route/get/one`

| Parameter | Type | Description |
|-----------|------|-------------|
| `$routeId` | `string` | Route ID from `getRoutes()` |

**Returns:** Route object with additional field metadata:
- `from.fields[]` — source fields (maps to `fromValues`)
- `to.fields[]` — destination fields (maps to `toValues`)
- `fields[]` — route-level fields (maps to `routeValues`)

**Throws:** `BlinkBitAPIException`

```php
$route = $api->getRoute('689067b08d3e62fe8cc80d4e');

$toFields = $route['to']['fields'] ?? [];
foreach ($toFields as $field) {
    echo "{$field['name']}: {$field['_id']} "
       . ($field['required'] ? '(required)' : '(optional)')
       . PHP_EOL;
}
```

---

## Orders

### createOrder()

```php
public function createOrder(array $params): array
```

Create a new exchange order.

**Endpoint:** `POST public/exchanger/order/create`

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| `routeId` | `string` | Yes | — | Route ID |
| `amount` | `string` | Yes | — | Exchange amount |
| `toValues` | `array` | Yes* | `[]` | Destination fields `[{"key":"...", "value":"..."}]` |
| `fromValues` | `mixed` | No | `stdClass` | Source fields (empty object if not needed) |
| `routeValues` | `array` | No | `[]` | Route fields `[{"_id":"...", "value":"..."}]` |
| `agreement` | `bool` | No | `true` | Accept terms |
| `skipPreview` | `bool` | No | `true` | Skip preview step |
| `lang` | `string` | No | `"en"` | Language code |

*Required when `skipPreview` is `true`.

**Returns:** Order object with `uid`, `rid`, `secret`, `inAmount`, `outAmount`.

**Throws:** `BlinkBitAPIException`

```php
$order = $api->createOrder([
    'routeId' => '689067b08d3e62fe8cc80d4e',
    'amount'  => '10',
    'toValues' => [
        ['key' => 'email', 'value' => 'user@example.com'],
    ],
]);
```

---

### getOrder()

```php
public function getOrder(string $orderUID, string $orderSecret): array
```

Retrieve current order details.

**Endpoint:** `GET public/exchanger/order/get`

| Parameter | Type | Description |
|-----------|------|-------------|
| `$orderUID` | `string` | Order UID (`uid` or `rid` from `createOrder()`) |
| `$orderSecret` | `string` | Order secret from `createOrder()` |

**Returns:** Full order object including status, amounts, route details, deposit address, expiration time.

**Throws:** `BlinkBitAPIException`

```php
$order = $api->getOrder('1668', 'MEXiZUccrpzYEODwR4QAwhw8');

echo "Status: " . $order['status'] . PHP_EOL;
echo "Expires: " . $order['expiresAt'] . PHP_EOL;
```

---

### updateOrderStatus()

```php
public function updateOrderStatus(string $orderUID, string $orderSecret, string $status): array
```

Update an order's status (e.g. confirm a preview order).

**Endpoint:** `PUT public/exchanger/order/update-status`

| Parameter | Type | Description |
|-----------|------|-------------|
| `$orderUID` | `string` | Order UID |
| `$orderSecret` | `string` | Order secret |
| `$status` | `string` | New status: `waitPayment`, `inProgress`, or `deleted` |

**Returns:** Updated order object.

**Throws:** `BlinkBitAPIException`

```php
$result = $api->updateOrderStatus('1668', 'MEXiZUccrpzYEODwR4QAwhw8', 'waitPayment');
```

---

### confirmWalletPayment()

```php
public function confirmWalletPayment(string $orderId): array
```

Confirm wallet payment for a withdrawal order. Triggers the internal wallet debit — equivalent to clicking "Pay from my wallet" in the UI.

**Endpoint:** `POST /service/merchant_call/internal_balance/url_confirm_pay`

| Parameter | Type | Description |
|-----------|------|-------------|
| `$orderId` | `string` | MongoDB `_id` of the order (from `createOrder()` response) |

**Returns:** Result object with `ok` and `message`.

**Throws:** `BlinkBitAPIException`, `RuntimeException`

```php
$order = $api->createOrder([...]);

// Confirm the withdrawal — triggers wallet debit
$result = $api->confirmWalletPayment($order['_id']);
// {"ok": 1, "message": "Init payment we start check payment, it can take few minutes."}
```

> **Important:** Use the `_id` field (MongoDB ObjectId string) from the `createOrder()` response, **not** the numeric `uid`.

---

## URL Helpers

### getPaymentUrl()

```php
public function getPaymentUrl($orderUID, string $orderSecret, string $lang = 'en'): string
```

Generate the payment page URL for an order. For **withdrawal orders**, redirect the user to this URL — they must click "Pay from my wallet" to authorize the wallet debit.

| Parameter | Type | Description |
|-----------|------|-------------|
| `$orderUID` | `int\|string` | Order UID from `createOrder()` |
| `$orderSecret` | `string` | Order secret from `createOrder()` |
| `$lang` | `string` | Language code (default: `"en"`) |

**Returns:** Full payment page URL.

```php
$url = $api->getPaymentUrl($order['uid'], $order['secret']);
// "https://www.blinkbit.co/en/payment/1680/MEXiZUccrpzYEODwR4QAwhw8"

// Redirect user (e.g. in a web application):
header("Location: {$url}");
```

---

### getOrderUrl()

```php
public function getOrderUrl($orderUID, string $orderSecret, string $lang = 'en'): string
```

Generate the public order status page URL (read-only view).

| Parameter | Type | Description |
|-----------|------|-------------|
| `$orderUID` | `int\|string` | Order UID from `createOrder()` |
| `$orderSecret` | `string` | Order secret from `createOrder()` |
| `$lang` | `string` | Language code (default: `"en"`) |

**Returns:** Full order page URL.

```php
$url = $api->getOrderUrl($order['uid'], $order['secret']);
// "https://www.blinkbit.co/en/order/1680/MEXiZUccrpzYEODwR4QAwhw8"
```

---

## Static Helpers

### parseIpnPayload()

```php
public static function parseIpnPayload(string $rawBody): array
```

Parse an IPN/webhook POST body (`application/x-www-form-urlencoded`).

```php
$params = BlinkBitAPI::parseIpnPayload(file_get_contents('php://input'));
```

---

### computeIpnHash()

```php
public static function computeIpnHash(array $params, string $ipnSecret): string
```

Compute the expected IPN checksum:

```
SHA256(orderId:newStatus:inAmount:outAmount:xml_from:xml_to:timestamp:ipnSecret)
```

---

### verifyIpnSignature()

```php
public static function verifyIpnSignature(array $params, string $ipnSecret): bool
```

Verify the `hash` field in a parsed IPN payload. Returns `false` when the hash is missing or invalid.

```php
$params = BlinkBitAPI::parseIpnPayload(file_get_contents('php://input'));

if (!BlinkBitAPI::verifyIpnSignature($params, $ipnSecret)) {
    http_response_code(403);
    exit;
}
```

See [Webhooks (IPN)](webhooks.md) for the full IPN field list and status codes.

---

### isFinalStatus()

```php
public static function isFinalStatus(string $status): bool
```

Check if an order status is terminal (no further changes expected).

| Status | Terminal |
|--------|----------|
| `done`, `returned`, `deleted` | Yes |
| `new`, `waitPayment`, `inProgress`, `inProgressPayout` | No (active) |
| `errorPayment`, `errorPayout` | No (error — awaiting resolution) |
| `hold` | No (frozen — manual review) |

```php
if (BlinkBitAPI::isFinalStatus($order['status'])) {
    echo "Order is complete." . PHP_EOL;
}
```

---

### estimateOutputAmount()

```php
public static function estimateOutputAmount($inAmount, array $route, int $decimals = null): string
```

Estimate the expected **output** amount for a given **input** amount. This is a client-side estimation — the actual `outAmount` is calculated server-side and returned in the `createOrder()` response.

**Formula:** `outAmount = inAmount / rateFullNumber − outFeeAmount`

| Parameter | Type | Description |
|-----------|------|-------------|
| `$inAmount` | `float\|string` | Input amount |
| `$route` | `array` | Route object from `getRoutes()` |
| `$decimals` | `int\|null` | Override precision (`null` = auto from `route.to.decimal`) |

**Returns:** Estimated output amount as string. Precision is auto-detected from the route's `to.decimal` field.

```php
$routes = $api->getRoutes();
$route  = $routes[0]; // e.g. TAPI ERC20 -> TAPI Wallet

$estimated = BlinkBitAPI::estimateOutputAmount(10, $route);
echo "Estimated output: {$estimated}"; // "8.95"

// The actual amount is in the createOrder() response:
$order = $api->createOrder([...]);
echo "Actual output: " . $order['outAmount']; // server-calculated
```

> **Note:** The `amount` parameter in `createOrder()` is always the **input** amount. The API does not support specifying a desired output amount — the server calculates `outAmount` based on the current rate and fees.

---

### getDepositAddress()

```php
public static function getDepositAddress(array $order): ?string
```

Extract the deposit wallet address from an order object.

**Path:** `order.route.from.paymentDetails.merchant.data.merchantData.walletAddr`

Returns `null` if the address is not available (e.g. withdrawal orders).

```php
$address = BlinkBitAPI::getDepositAddress($order);
// "0xa1430858f8b9e21f973d9be60a81757f21f293dc"
```

---

### getRequiredConfirmations()

```php
public static function getRequiredConfirmations(array $order): ?int
```

Extract the number of blockchain confirmations required.

**Path:** `order.route.from.paymentDetails.merchant.data.merchantData.confirmationsNeed`

Returns `null` if not available.

```php
$confirms = BlinkBitAPI::getRequiredConfirmations($order);
// 7
```

---

## Low-Level Request

### request()

```php
public function request(string $method, array $param = []): array
```

Execute a raw API request with automatic authentication. Use this for endpoints not yet wrapped by the SDK.

| Parameter | Type | Description |
|-----------|------|-------------|
| `$method` | `string` | `"HTTP_METHOD:endpoint"` e.g. `"GET:public/exchanger/route/get"` |
| `$param` | `array` | `['get' => [...], 'post' => [...]]` |

**Returns:** Parsed response data (unwrapped from `success`/`data` envelope).

**Throws:** `BlinkBitAPIException` on API errors, `RuntimeException` on transport errors.

```php
$data = $api->request('GET:test/health');

$data = $api->request('POST:public/exchanger/order/create', [
    'post' => [
        'routeId' => '...',
        'amount'  => '10',
    ],
]);
```

---

## BlinkBitAPIException

Custom exception for API-level errors. Extends `RuntimeException`.

### getErrorData()

```php
public function getErrorData(): array
```

Returns the full error payload from the API response for debugging.

```php
try {
    $order = $api->createOrder([...]);
} catch (BlinkBitAPIException $e) {
    echo $e->getMessage();        // "API error: Param toValues is required..."
    print_r($e->getErrorData());  // Full error object from API
}
```
