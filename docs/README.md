# BlinkBit PHP SDK

Official PHP SDK for the BlinkBit REST API. This guide covers everything you need to integrate cryptocurrency exchange functionality into your e-commerce platform or application.

## What is BlinkBit?

BlinkBit is a cryptocurrency exchange platform that provides a REST API for programmatic order management. It supports:

- **Deposit** — user sends crypto to a system-generated address; funds are credited to an internal wallet
- **Withdrawal** — system sends crypto from an internal wallet to a user-provided address
- **Swap** — cross-asset or cross-chain exchanges (e.g. USDT ERC20 to USDC ERC20)

## Integration Flow

The typical integration follows these steps:

```mermaid
flowchart LR
    A["1. getRoutes()"] --> B["2. createOrder()"]
    B --> C["3. getOrder()"]
    C --> D[Wait for payment]
    D --> E["4a. Poll status"]
    D --> F["4b. Webhook IPN"]
    E --> G[Final status]
    F --> G
```

| Step | Method | Description |
|------|--------|-------------|
| 1 | `getRoutes()` | Fetch available exchange routes (pairs, rates, limits) |
| 2 | `createOrder()` | Create an exchange order for a specific route |
| 3 | `getOrder()` | Retrieve order details (deposit address, status) |
| 4a | Polling | Poll `getOrder()` every 30s as a fallback |
| 4b | Webhook | Receive IPN notifications on status change (primary) |

## Deposit vs Withdrawal

| | Deposit | Withdrawal |
|---|---------|------------|
| Direction | Blockchain -> Internal Wallet | Internal Wallet -> Blockchain |
| Address | System generates deposit address | User provides payout address |
| `toValues` | `email` (identifies wallet owner) | `email` + `wallet` (payout address) |
| `fromValues` | Empty (stdClass) | Empty (stdClass) |
| Use case | User deposits crypto into platform | User withdraws crypto from platform |

## Links

- [Swagger UI](https://www.blinkbit.co/service/api-docs/#/) — interactive API explorer
## Next Steps

1. [Set up authentication](authentication.md)
2. [Install the SDK](getting-started.md)
3. [Fetch available routes](routes.md)
4. [Create your first order](create-order.md)
