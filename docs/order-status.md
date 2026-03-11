# Order Status & Polling

After creating an order, you need to track its status until it reaches a final state. There are two mechanisms:

1. **Webhooks (IPN)** — primary, real-time notifications (see [Webhooks](webhooks.md))
2. **Polling** — fallback, periodically calling `getOrder()`

## Get Order Details

```php
$order = $api->getOrder((string) $orderUID, $orderSecret);
```

**Endpoint:** `GET public/exchanger/order/get`

### Response

```json
{
  "status": "waitPayment",
  "inAmount": 10,
  "outAmount": 8.95,
  "createdAt": "2026-03-11T09:35:26.761Z",
  "expiresAt": "2026-03-11T10:05:26.745Z",
  "route": {
    "routeId": "69b1312318bf5aba3d98e1ed",
    "from": {
      "name": "TAPI ERC20",
      "symbol": "TAPI",
      "paymentDetails": {
        "merchant": {
          "data": {
            "merchantData": {
              "walletAddr": "0xa1430858f8b9e21f973d9be60a81757f21f293dc",
              "confirmationsNeed": "7",
              "showQR": true
            }
          }
        }
      }
    },
    "to": {
      "name": "TAPI Wallet",
      "symbol": "TAPI"
    }
  },
  "toValues": [
    { "field": "email", "name": "User email", "value": "user@example.com" }
  ],
  "rate": 0.995,
  "feeToAmount": 1
}
```

## Order Status Lifecycle

```mermaid
flowchart TD
    waitPayment[waitPayment] --> hold[hold]
    hold --> inProgressPayout[inProgressPayout]
    inProgressPayout --> done[done]
    waitPayment --> expired[expired]
    hold --> errorPayout[errorPayout]
    inProgressPayout --> errorPayout
    errorPayout --> returned[returned]
    waitPayment --> cancelled[cancelled]
    waitPayment --> deleted[deleted]
```

### Status Descriptions

| Status | Type | Description |
|--------|------|-------------|
| `waitPayment` | Active | Waiting for user to send funds to deposit address |
| `hold` | Active | Payment received, awaiting blockchain confirmations |
| `inProgressPayout` | Active | Confirmations received, payout is being processed |
| `done` | **Final** | Order completed successfully |
| `expired` | **Final** | Payment window expired (order TTL exceeded) |
| `cancelled` | **Final** | Order cancelled by user or system |
| `deleted` | **Final** | Order deleted |
| `errorPayout` | Active | Payout failed (may retry or return) |
| `returned` | **Final** | Funds returned to sender after payout error |
| `failed` | **Final** | Order failed permanently |
| `refund` | **Final** | Funds refunded |

### Real Example: Successful Deposit

Based on actual tested order lifecycle:

```
waitPayment → hold → inProgressPayout → done
```

1. **waitPayment** — order created, deposit address generated, waiting for user to send crypto
2. **hold** — blockchain transaction detected, waiting for required confirmations (e.g. 7)
3. **inProgressPayout** — confirmations reached, crediting funds to internal wallet
4. **done** — funds credited, order complete

## Check if Status is Final

Use the static helper to determine if an order has reached a terminal state:

```php
$order  = $api->getOrder((string) $uid, $secret);
$status = $order['status'];

if (BlinkBitAPI::isFinalStatus($status)) {
    echo "Order finished with status: {$status}" . PHP_EOL;
} else {
    echo "Order still in progress: {$status}" . PHP_EOL;
}
```

Final statuses: `done`, `deleted`, `returned`, `expired`, `cancelled`, `failed`, `error`, `refund`, `success`, `completed`

## Polling Strategy

Polling should be used **only as a fallback** when webhooks are not received.

### Recommended Strategy

| Parameter | Value | Rationale |
|-----------|-------|-----------|
| Interval | 30 seconds | Balance between responsiveness and API load |
| Max duration | 30 minutes | Default order TTL |
| Adaptive | Use `expiresAt` | Adjust duration based on order expiration |
| Stop condition | Final status reached | Stop immediately, don't waste requests |

### Implementation

```php
$uid    = (string) $order['uid'];
$secret = $order['secret'];

$pollInterval = 30; // seconds
$maxAttempts  = 60; // 30 min at 30s intervals

// Adjust to order expiration
$details   = $api->getOrder($uid, $secret);
$expiresAt = $details['expiresAt'] ?? null;

if ($expiresAt) {
    $remaining   = strtotime($expiresAt) - time();
    $maxAttempts = (int) ceil($remaining / $pollInterval) + 2;
}

// Polling loop
$lastStatus = $details['status'] ?? 'unknown';

for ($i = 0; $i < $maxAttempts; $i++) {
    sleep($pollInterval);

    $details = $api->getOrder($uid, $secret);
    $status  = $details['status'] ?? 'unknown';

    if ($status !== $lastStatus) {
        echo "Status changed: {$lastStatus} -> {$status}" . PHP_EOL;
        $lastStatus = $status;
    }

    if (BlinkBitAPI::isFinalStatus($status)) {
        echo "Order completed: {$status}" . PHP_EOL;
        break;
    }
}
```

### Best Practices

- **Always prefer webhooks** over polling for production systems
- **Respect rate limits** — do not poll more frequently than every 30 seconds
- **Stop polling immediately** once a final status is reached
- **Log status transitions** for debugging and auditing
- **Handle exceptions** — network errors should not crash the polling loop

## Next Steps

- [Set up webhooks for real-time status updates](webhooks.md)
- [Full SDK method reference](reference.md)
