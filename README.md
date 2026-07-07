# BlinkBit PHP SDK

PHP SDK for the BlinkBit cryptocurrency exchange REST API.

## Features

- **Deposit** — user sends crypto to a system-generated address
- **Withdrawal** — system sends crypto to a user-provided address
- **Swap** — cross-asset or cross-chain exchange
- Automatic HMAC-SHA256 authentication
- Status polling with expiration-aware intervals
- Webhook (IPN) signature verification
- Zero external dependencies — uses only built-in PHP extensions

## Requirements

- PHP 7.4+ (or PHP 8.x)
- `php-curl` extension
- `php-json` extension

## Installation

### Option A: Composer

```bash
composer require blinkbit/php-sdk
```

```php
require 'vendor/autoload.php';

$api = new BlinkBitAPI($url, $key, $secret);
```

### Option B: Manual

Copy `src/` into your project and require the main file:

```php
require_once __DIR__ . '/src/BlinkBitAPI.php';

$api = new BlinkBitAPI($url, $key, $secret);
```

## Quick Start

```php
<?php

require_once __DIR__ . '/src/BlinkBitAPI.php';

$config = require __DIR__ . '/config.php';
$api    = new BlinkBitAPI($config['apiUrl'], $config['apiKey'], $config['apiSecret']);

// 1. Fetch available routes
$routes = $api->getRoutes();

// 2. Create a deposit order
$order = $api->createOrder([
    'routeId'  => $routes[0]['routeId'],
    'amount'   => '10',
    'toValues' => [
        ['key' => 'email', 'value' => 'user@example.com'],
    ],
]);

// 3. Get deposit address
$details = $api->getOrder((string) $order['uid'], $order['secret']);
$address = BlinkBitAPI::getDepositAddress($details);

echo "Send {$order['inAmount']} to {$address}" . PHP_EOL;
```

## Configuration

Copy the example config and fill in your credentials:

```bash
cp config.example.php config.php
```

Generate API keys at your BlinkBit admin panel (`/api-key/`).

> **Never commit `config.php`** — it is already in `.gitignore`.

## SDK Methods

| Method | Description |
|--------|-------------|
| `getRoutes()` | List all available exchange routes |
| `getRoute($id)` | Get single route with required form fields |
| `createOrder($params)` | Create a deposit, withdrawal, or swap order |
| `getOrder($uid, $secret)` | Retrieve order details and status |
| `updateOrderStatus($uid, $secret, $status)` | Update order status (e.g. confirm preview) |
| `BlinkBitAPI::isFinalStatus($status)` | Check if order reached a terminal state |
| `BlinkBitAPI::parseIpnPayload($rawBody)` | Parse IPN webhook body (form-urlencoded) |
| `BlinkBitAPI::verifyIpnSignature($params, $ipnSecret)` | Verify IPN webhook signature |
| `BlinkBitAPI::getDepositAddress($order)` | Extract deposit wallet address from order |
| `BlinkBitAPI::getRequiredConfirmations($order)` | Extract required blockchain confirmations |
| `request($method, $params)` | Low-level request for unwrapped endpoints |

## Examples

Run the examples in order to see the full integration flow:

```bash
php examples/1_routes.php          # Fetch routes and field requirements
php examples/2_create_order.php    # Create a deposit order
php examples/3_get_order.php       # Get order details + deposit address
php examples/4_poll_status.php     # Poll until final status
```

See `examples/webhook_listener.php` for an IPN receiver with hash verification.

## Documentation

Full integration guide is available in the [`docs/`](docs/) directory (GitBook-compatible):

- [Introduction](docs/README.md)
- [Authentication](docs/authentication.md)
- [Getting Started](docs/getting-started.md)
- [Routes](docs/routes.md)
- [Create Order](docs/create-order.md)
- [Order Status & Polling](docs/order-status.md)
- [Webhooks (IPN)](docs/webhooks.md)
- [SDK Reference](docs/reference.md)

## Project Structure

```
├── src/
│   ├── BlinkBitAPI.php             # SDK client
│   └── BlinkBitAPIException.php    # Custom exception
├── examples/
│   ├── 1_routes.php
│   ├── 2_create_order.php
│   ├── 3_get_order.php
│   ├── 4_poll_status.php
│   └── webhook_listener.php
├── docs/                           # GitBook documentation
├── config.example.php              # Config template
├── composer.json                   # Composer package definition
└── README.md
```

## License

Proprietary. For authorized integrators only.
