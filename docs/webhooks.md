# Webhooks (IPN)

Webhooks (Instant Payment Notifications) are the **primary mechanism** for receiving real-time order status updates. The system sends an HTTP POST request to your configured URL whenever an order status changes.

Polling should only be used as a fallback.

## How It Works

```mermaid
sequenceDiagram
    participant Platform as Your Platform
    participant API as BlinkBit API
    participant User as User

    Platform->>API: createOrder(ipnUrl, ipnSecret)
    API-->>Platform: Order created (uid, secret)
    User->>API: Sends payment
    API->>Platform: POST ipnUrl (status: inProgress)
    Platform-->>API: 200 OK
    API->>Platform: POST ipnUrl (status: inProgressPayout)
    Platform-->>API: 200 OK
    API->>Platform: POST ipnUrl (status: done)
    Platform-->>API: 200 OK
```

## Setup

### 1. Deploy a Webhook Listener

Your webhook endpoint must:
- Accept `POST` requests
- Return HTTP `200 OK` response
- Be publicly accessible (not `localhost`)

### 2. Pass IPN URL When Creating Orders

Include `ipnUrl` and optionally `ipnSecret` in your order creation:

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

## Webhook Listener Example

```php
<?php

$ipnSecret = 'your-random-secret-string';

$rawBody = file_get_contents('php://input');
$headers = getallheaders();
$body    = json_decode($rawBody, true);

// Verify hash signature
$receivedHash = $headers['X-IPN-Hash'] ?? $headers['x-ipn-hash'] ?? $headers['hash'] ?? '';
$expectedHash = hash('sha256', $rawBody . $ipnSecret);

if (!hash_equals($expectedHash, $receivedHash)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid signature']);
    exit;
}

// Process the webhook
$orderUID = $body['orderUID'] ?? null;
$status   = $body['status']   ?? null;

// Handle status change in your application
switch ($status) {
    case 'inProgress':
        // Payment detected, waiting for confirmations
        break;
    case 'inProgressPayout':
        // Confirmations received, processing payout
        break;
    case 'done':
        // Order completed — credit user account
        break;
    case 'errorPayment':
        // Inbound payment failed — notify user
        break;
    case 'errorPayout':
        // Payout failed — alert admin + notify user
        break;
    case 'returned':
        // Funds returned — notify user
        break;
    case 'deleted':
        // Order cancelled
        break;
    case 'hold':
        // Frozen — alert admin, manual review required
        break;
}

// Always respond 200 OK
header('Content-Type: application/json');
http_response_code(200);
echo json_encode(['status' => 'ok']);
```

## Hash Verification

The webhook request includes a hash header for signature verification:

```
Hash = SHA256(rawRequestBody + ipnSecret)
```

```php
$receivedHash = $headers['X-IPN-Hash'] ?? $headers['hash'] ?? '';
$expectedHash = hash('sha256', $rawBody . $ipnSecret);
$isValid      = hash_equals($expectedHash, $receivedHash);
```

> **Security:** Always verify the hash before processing a webhook. Use `hash_equals()` for timing-safe comparison to prevent timing attacks.

## Local Testing

For local development, use a tunnel service to expose your local server:

### Using ngrok

```bash
# Start PHP built-in server
php -S 0.0.0.0:8080 webhook_listener.php

# In another terminal, start ngrok
ngrok http 8080
```

ngrok will provide a public URL like `https://abc123.ngrok.io` — use this as your `ipnUrl`.

### Logging Webhooks

The SDK includes a full webhook listener (`webhook_listener.php`) that logs all incoming requests to `output/webhook_log.txt` and saves each webhook as a separate JSON file:

```
output/
  webhook_log.txt                    — Append log of all webhooks
  webhook_20260311_093526_abc123.json — Individual webhook payloads
```

## Best Practices

| Practice | Description |
|----------|-------------|
| **Verify signature** | Always check the hash header before processing |
| **Respond quickly** | Return 200 OK immediately, process asynchronously if needed |
| **Idempotency** | Handle duplicate webhooks gracefully (same status may be sent twice) |
| **Fallback polling** | Use polling as backup if webhook is not received within expected time |
| **HTTPS only** | Always use HTTPS for your webhook URL in production |
| **Log everything** | Store raw webhook payloads for debugging |

## Next Steps

- [Full SDK method reference](reference.md)
