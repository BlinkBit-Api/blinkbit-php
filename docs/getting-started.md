# Getting Started

## Requirements

- **PHP 7.4+** (or PHP 8.x)
- **php-curl** extension
- **php-json** extension (usually included by default)

### Install PHP (Ubuntu/Debian)

```bash
sudo apt update
sudo apt install -y php php-curl php-json php-mbstring
```

Verify installation:

```bash
php -v
php -m | grep -E "curl|json"
```

## SDK Installation

Copy the SDK files into your project:

```
your-project/
  src/
    BlinkBitAPI.php
    BlinkBitAPIException.php
  examples/
    1_routes.php
    2_create_order.php
    3_get_order.php
    4_poll_status.php
    webhook_listener.php
  config.php
```

No Composer or external dependencies required — the SDK uses only built-in PHP extensions.

## Configuration

Create a `config.php` file with your API credentials:

```php
<?php

return [
    'apiUrl'    => 'https://your-domain.com/service/api/v1/',
    'apiKey'    => 'EX_YOUR_API_KEY_HERE',
    'apiSecret' => 'your_api_secret_here',
];
```

> **Security:** Add `config.php` to your `.gitignore` to keep credentials out of version control.

## Quick Start

Fetch available exchange routes in 5 lines:

```php
<?php

require_once __DIR__ . '/src/BlinkBitAPI.php';
$config = require __DIR__ . '/config.php';

$api    = new BlinkBitAPI($config['apiUrl'], $config['apiKey'], $config['apiSecret']);
$routes = $api->getRoutes();

foreach ($routes as $route) {
    echo $route['from']['name'] . ' -> ' . $route['to']['name'] . PHP_EOL;
}
```

## Create Your First Order

```php
try {
    $order = $api->createOrder([
        'routeId' => '689067b08d3e62fe8cc80d4e',
        'amount'  => '10',
        'toValues' => [
            ['key' => 'email', 'value' => 'user@example.com'],
        ],
    ]);

    echo "Order UID: " . $order['uid'] . PHP_EOL;
    echo "Secret:    " . $order['secret'] . PHP_EOL;

} catch (BlinkBitAPIException $e) {
    echo "API error: " . $e->getMessage() . PHP_EOL;
    print_r($e->getErrorData());
}
```

## Error Handling

The SDK throws two types of exceptions:

| Exception | When | Contains |
|-----------|------|----------|
| `BlinkBitAPIException` | API returns an error response | `getErrorData()` — full error payload |
| `RuntimeException` | Network/transport failure | cURL error or HTTP status code |

```php
try {
    $order = $api->createOrder([...]);
} catch (BlinkBitAPIException $e) {
    // API-level error (validation, auth, etc.)
    echo $e->getMessage();
    print_r($e->getErrorData());
} catch (RuntimeException $e) {
    // Transport error (timeout, DNS, SSL)
    echo $e->getMessage();
}
```

## Next Steps

- [Understand available routes](routes.md)
- [Create deposit and withdrawal orders](create-order.md)
- [Track order status](order-status.md)
