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
    new[new] --> waitPayment[waitPayment]
    waitPayment --> inProgress[inProgress]
    inProgress --> inProgressPayout[inProgressPayout]
    inProgressPayout --> done[done]
    waitPayment --> deleted[deleted]
    inProgress --> errorPayment[errorPayment]
    inProgressPayout --> errorPayout[errorPayout]
    errorPayout --> returned[returned]
    waitPayment -.-> hold[hold]
    inProgress -.-> hold
    inProgressPayout -.-> hold

    style done fill:#4CAF50,color:#fff
    style errorPayment fill:#e91e63,color:#fff
    style errorPayout fill:#e91e63,color:#fff
    style returned fill:#9e9e9e,color:#fff
    style deleted fill:#9e9e9e,color:#fff
    style hold fill:#ff9800,color:#000
```

### Status Descriptions

| Status | Type | Description |
|--------|------|-------------|
| `new` | Active | Order created |
| `waitPayment` | Active | Waiting for customer to send funds |
| `inProgress` | Active | Payment detected; processing / waiting for confirmations |
| `inProgressPayout` | Active | Inbound payment accepted; order queued for payout/settlement |
| `done` | **Terminal** | Success — funds credited / payout completed |
| `errorPayment` | Error | Inbound payment failed — awaiting resolution |
| `errorPayout` | Error | Payout failed — awaiting resolution |
| `hold` | Frozen | Manual review required |
| `returned` | **Terminal** | Funds returned to sender (exchange conditions not met) |
| `deleted` | **Terminal** | Order cancelled / deleted |

> **`errorPayment`, `errorPayout`, and `hold` are not terminal.** These statuses indicate a problem that needs resolution. The order may still transition to `returned`, `deleted`, or be retried. Alert your admin team when these statuses are received.

### Happy Path

```
new → waitPayment → inProgress → inProgressPayout → done
```

1. **new** — order created in the system
2. **waitPayment** — deposit address generated, waiting for user to send crypto
3. **inProgress** — blockchain transaction detected, waiting for required confirmations
4. **inProgressPayout** — confirmations reached, payout/settlement queued
5. **done** — funds credited, order complete

### Failure Paths

Failure transitions vary by route, but usually end in:

- **`errorPayment`** — deposit/inbound payment failed
- **`errorPayout`** — payout failed
- **`returned`** — funds returned to sender
- **`deleted`** — order cancelled

## Terminal States

Stop polling and finalize your internal state when the order reaches one of these:

`done` · `returned` · `deleted`

> **Note:** `errorPayment` and `errorPayout` are **not terminal**. They indicate an error that may still be resolved (e.g. retry, manual intervention, or transition to `returned`/`deleted`). Continue polling or wait for webhook updates when you receive an error status.

Use the static helper to check:

```php
$order  = $api->getOrder((string) $uid, $secret);
$status = $order['status'];

if (BlinkBitAPI::isFinalStatus($status)) {
    echo "Order finished with status: {$status}" . PHP_EOL;
} else {
    echo "Order still in progress: {$status}" . PHP_EOL;
}
```

### Recommended Partner Handling

| Status | Action |
|--------|--------|
| `done` | Notify customer — order completed |
| `errorPayment` | Notify customer — payment failed |
| `errorPayout` | Alert admin + notify customer — payout failed |
| `returned` | Notify customer — funds returned |
| `deleted` | Update internal state — order cancelled |
| `hold` | Alert admin — manual review required |

## Polling Strategy

Polling should be used **only as a fallback** when webhooks are not received.

### Recommended Strategy

| Parameter | Value | Rationale |
|-----------|-------|-----------|
| Interval | 30–60 seconds | Balance between responsiveness and API load |
| Max duration | Up to 30 minutes | Typical order lifetime |
| Adaptive | Use `expiresAt` | Adjust duration based on order expiration / payment window |
| Stop condition | Terminal status reached | Stop immediately on `done`, `returned`, `deleted` |

> The exact polling duration may depend on the order lifetime configured by the exchange operator (payment window, order expiration). Processing time can vary depending on the exchange workflow.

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
