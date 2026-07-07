# Webhooks (IPN)

Webhooks (Instant Payment Notifications) notify your server when an order status changes. Use them as the **primary** status channel; polling is a fallback only.

> **Delivery:** IPN is sent **once** per status change. Delivery is **not guaranteed** — if your server does not respond with HTTP 200, the notification is **not retried**. Always implement polling as backup (see [Order Status & Polling](order-status.md)).

## How It Works

```mermaid
sequenceDiagram
    participant Platform as Your Platform
    participant API as BlinkBit API
    participant User as User

    Platform->>API: createOrder(ipnUrl, ipnSecret)
    API-->>Platform: Order created (uid, secret)
    User->>API: Sends payment
    API->>Platform: POST ipnUrl (newStatus: inProgress)
    Platform-->>API: 200 OK
    API->>Platform: POST ipnUrl (newStatus: done)
    Platform-->>API: 200 OK
```

## Setup

### 1. Deploy a Webhook Listener

Your endpoint must:

- Accept `POST` requests
- Return HTTP `200 OK`
- Be publicly accessible (HTTPS in production)

### 2. Pass IPN Parameters When Creating Orders

```php
$order = $api->createOrder([
    'routeId'   => '...',
    'amount'    => '10',
    'toValues'  => [
        ['key' => 'email', 'value' => 'user@example.com'],
    ],
    'ipnUrl'    => 'https://your-domain.com/webhook.php',
    'ipnSecret' => 'your-random-secret-string',
]);
```

| Parameter | Description |
|-----------|-------------|
| `ipnUrl` | HTTPS URL that receives status notifications |
| `ipnSecret` | Random string used to verify the `hash` field in each IPN |
| `clientCallbackUrl` | Optional — return URL shown to the user after payment |
| `hideOutData` | Optional — hide recipient details on the payment page |

> **Important:** `ipnSecret` is **not** the same as `apiSecret`. Use the secret you pass in `createOrder()` for IPN verification.

## Request Format

BlinkBit sends IPN as **`application/x-www-form-urlencoded`** (not JSON).

```
POST https://your-domain.com/webhook.php
Content-Type: application/x-www-form-urlencoded

orderUID=3701
&orderId=6a4ce41f172706d96ce373db
&newStatus=deleted
&oldStatus=waitPayment
&inAmount=6.04
&outAmount=5
&xml_from=USDTERC20
&xml_to=USDT_wallet
&timestamp=1783424047131
&toValues[]=...
&hash=279f9ec6cbc4337a711c0382a0461de094280689d127cf875456449b6b61a112
```

The signature is in the **`hash` form field**, not in an HTTP header.

### IPN Fields

| Field | Type | Description |
|-------|------|-------------|
| `orderUID` | number | Order UID |
| `orderId` | string | MongoDB ObjectId of the order |
| `newStatus` | string | Current status after the change |
| `oldStatus` | string | Previous status (when available) |
| `inAmount` | string | Input amount |
| `outAmount` | string | Output amount |
| `xml_from` | string | Source asset identifier |
| `xml_to` | string | Destination asset identifier |
| `timestamp` | number | Unix timestamp (ms) of the notification |
| `toValues` | array | Order destination field values |
| `hash` | string | Request checksum (see below) |

## Hash Verification

```
Hash = SHA256(orderId:newStatus:inAmount:outAmount:xml_from:xml_to:timestamp:ipnSecret)
```

Example string:

```
6a4ce41f172706d96ce373db:deleted:6.04:5:USDTERC20:USDT_wallet:1783424047131:your-ipn-secret
```

Fields **not** included in the hash: `orderUID`, `oldStatus`, `toValues`, `hash`.

### Using the SDK

```php
<?php

require_once __DIR__ . '/src/BlinkBitAPI.php';

$ipnSecret = 'your-random-secret-string';
$rawBody   = file_get_contents('php://input');
$params    = BlinkBitAPI::parseIpnPayload($rawBody);

if (!BlinkBitAPI::verifyIpnSignature($params, $ipnSecret)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid signature']);
    exit;
}

$orderUID  = $params['orderUID'] ?? null;
$newStatus = $params['newStatus'] ?? null;

switch ($newStatus) {
    case 'inProgress':
        break;
    case 'inProgressPayout':
        break;
    case 'done':
        break;
    case 'errorPayment':
        break;
    case 'errorPayout':
        break;
    case 'returned':
        break;
    case 'deleted':
        break;
    case 'hold':
        break;
}

header('Content-Type: application/json');
http_response_code(200);
echo json_encode(['status' => 'ok']);
```

### Manual Verification

```php
$stringForHash = implode(':', [
    $params['orderId'],
    $params['newStatus'],
    $params['inAmount'],
    $params['outAmount'],
    $params['xml_from'],
    $params['xml_to'],
    $params['timestamp'],
    $ipnSecret,
]);

$expectedHash = hash('sha256', $stringForHash);
$isValid      = hash_equals($expectedHash, $params['hash'] ?? '');
```

> **Security:** Always verify the hash before processing. Use `hash_equals()` for timing-safe comparison.

## Order Statuses

| Status | Description |
|--------|-------------|
| `new` | New order |
| `waitPayment` | Waiting for user payment |
| `errorPayment` | Inbound payment error |
| `inProgress` | Payment detected, processing |
| `inProgressPayout` | In payout queue |
| `errorPayout` | Payout error |
| `hold` | Frozen — manual review |
| `done` | Completed successfully |
| `returned` | Paid but conditions not met — funds returned |
| `deleted` | Cancelled |

## Local Testing

```bash
# Start the example listener
php -S 0.0.0.0:8080 examples/webhook_listener.php

# Expose via ngrok (in another terminal)
ngrok http 8080
```

Use the ngrok HTTPS URL as `ipnUrl` when creating a test order.

The example listener logs all requests to `output/webhook_log.txt`.

Run the integration test (requires ngrok):

```bash
bash tests/e2e_webhook_production.sh
```

## Best Practices

| Practice | Description |
|----------|-------------|
| **Verify signature** | Check the `hash` form field before processing |
| **Respond quickly** | Return 200 OK immediately; process asynchronously if needed |
| **Fallback polling** | IPN is sent once and not retried — poll if no notification arrives |
| **HTTPS only** | Use HTTPS for `ipnUrl` in production |
| **Log raw payloads** | Store raw body + headers for debugging |

## Next Steps

- [Order status and polling intervals](order-status.md)
- [Full SDK method reference](reference.md)
