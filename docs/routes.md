# Routes

Routes define the available exchange pairs — which asset you send (from) and which asset you receive (to). Before creating an order, you must fetch routes to determine the correct `routeId` and understand which form fields are required.

## List All Routes

```php
$routes = $api->getRoutes();
```

**Endpoint:** `GET public/exchanger/route/get`

### Response

Returns an array of route objects:

```json
[
  {
    "routeId": "689067b08d3e62fe8cc80d4e",
    "from": {
      "name": "Tether ERC20",
      "symbol": "USDT",
      "min": "2.02",
      "max": "9999999"
    },
    "to": {
      "name": "Tether Wallet",
      "symbol": "USDT",
      "payoutEnabled": true
    },
    "rate": {
      "rateFullNumber": "1.005",
      "outFeeAmount": 1
    },
    "isAutoPayout": true
  }
]
```

### Key Fields

| Field | Description |
|-------|-------------|
| `routeId` | Unique route identifier — used in `createOrder()` |
| `from.name` / `from.symbol` | Source asset name and ticker |
| `to.name` / `to.symbol` | Destination asset name and ticker |
| `from.min` / `from.max` | Minimum and maximum exchange amount |
| `rate.rateFullNumber` | Exchange rate |
| `rate.outFeeAmount` | Fee deducted from the output amount |
| `isAutoPayout` | Whether payout is processed automatically |

## Flow Types

The flow type is determined by the from/to asset types:

| Flow | From | To | Description |
|------|------|----|-------------|
| **DEPOSIT** | Blockchain (ERC20, TRC20...) | Internal Wallet | User sends crypto to a system-generated address |
| **WITHDRAWAL** | Internal Wallet | Blockchain (ERC20, TRC20...) | System sends crypto to user-provided address |
| **SWAP** | Blockchain | Blockchain | Cross-chain or cross-asset exchange |

You can determine the flow type programmatically:

```php
$fromSymbol = strtolower($route['from']['symbol']);
$toSymbol   = strtolower($route['to']['symbol']);

if ($toSymbol === 'wallet') {
    $flow = 'DEPOSIT';
} elseif ($fromSymbol === 'wallet') {
    $flow = 'WITHDRAWAL';
} else {
    $flow = 'SWAP';
}
```

## Get Route Details

```php
$route = $api->getRoute('689067b08d3e62fe8cc80d4e');
```

**Endpoint:** `GET public/exchanger/route/get/one`

This returns the full route object including **required form fields** for order creation.

### Response Fields

The route detail response includes three field arrays:

```json
{
  "from": {
    "fields": []
  },
  "to": {
    "fields": [
      {
        "_id": "email",
        "name": "User email",
        "placeholder": "*****@****.***",
        "regexp": "",
        "required": true
      }
    ]
  },
  "fields": [
    {
      "_id": "68a6c2fd3bfd746eac192f20",
      "name": "Comment",
      "placeholder": "Provide comment",
      "regexp": "^[A-Z,a-z,0-9, ]+$",
      "required": false
    }
  ]
}
```

### Field Types

| Array | Maps to | Description |
|-------|---------|-------------|
| `from.fields` | `fromValues` | Source-side fields (e.g. sender wallet address) |
| `to.fields` | `toValues` | Destination-side fields (e.g. email, wallet address) |
| `fields` | `routeValues` | Route-level fields (e.g. comment, reference) |

### Field Object

| Property | Description |
|----------|-------------|
| `_id` | Field identifier — used as the key when submitting values |
| `name` | Human-readable field label |
| `placeholder` | Example or hint for the expected value |
| `regexp` | Validation regex (empty string = no validation) |
| `required` | Whether this field must be provided |

### How Fields Map to Order Parameters

When creating an order, the field `_id` values map to the order parameters:

| Route Field | Order Parameter | Format |
|-------------|----------------|--------|
| `to.fields[]` | `toValues` | `[{"key": "<_id>", "value": "..."}]` |
| `from.fields[]` | `fromValues` | `[{"key": "<_id>", "value": "..."}]` |
| `fields[]` | `routeValues` | `[{"_id": "<_id>", "value": "..."}]` |

> **Note:** `toValues` and `fromValues` use `{"key", "value"}` format, while `routeValues` uses `{"_id", "value"}` format.

## Example: List Routes with Fields

```php
$routes = $api->getRoutes();

foreach ($routes as $route) {
    $routeId = $route['routeId'];
    $detail  = $api->getRoute($routeId);

    echo $route['from']['name'] . ' -> ' . $route['to']['name'] . PHP_EOL;

    $toFields = $detail['to']['fields'] ?? [];
    foreach ($toFields as $field) {
        $req = $field['required'] ? 'REQUIRED' : 'optional';
        echo "  toField: {$field['name']} ({$req})" . PHP_EOL;
    }

    $routeFields = $detail['fields'] ?? [];
    foreach ($routeFields as $field) {
        $req = $field['required'] ? 'REQUIRED' : 'optional';
        echo "  routeField: {$field['name']} ({$req})" . PHP_EOL;
    }
}
```

## Next Steps

- [Create an order using a route](create-order.md)
