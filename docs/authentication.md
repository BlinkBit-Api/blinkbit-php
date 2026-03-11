# Authentication

All API requests must be authenticated using an HMAC-SHA256 hash signature. Each request includes your API key in a header and a computed hash that proves you possess the secret.

## API Credentials

Generate your API key and secret in the platform admin panel:

| Credential | Format | Example |
|------------|--------|---------|
| API Key | `EX_` prefix + hex string | `EX_YOUR_API_KEY_HERE` |
| API Secret | Hex string | `your_api_secret_here` |

> **Security:** Never expose your `apiSecret` in client-side code, logs, or version control. Store it in a server-side config file excluded from git.

## Hash Algorithm

Every request requires a `hash` header computed as follows:

```
1. Add nonce (millisecond timestamp) to GET parameters
2. Cast all GET parameter values to strings
3. Merge GET params + POST body into a single object
4. checksum = SHA256( JSON.stringify(merged) )
5. hash     = SHA256( checksum + apiSecret )
```

### Step-by-step Example

Given a `GET` request to `public/exchanger/route/get`:

```
GET params after nonce: { "nonce": "1741687200000" }
POST params:           {} (empty for GET)
Merged:                { "nonce": "1741687200000" }
JSON:                  '{"nonce":"1741687200000"}'
Checksum:              SHA256('{"nonce":"1741687200000"}')
                       = "a3f2b8c1d4e5..."
Hash:                  SHA256("a3f2b8c1d4e5..." + "your_api_secret_here...")
                       = "7e9a1b3c5d2f..."
```

### PHP Implementation

```php
private function generateHash(array $get, array $post): string
{
    $merged   = array_merge($get, $post);
    $json     = json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $checksum = hash('sha256', $json);

    return hash('sha256', $checksum . $this->apiSecret);
}
```

> **Important:** Use `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` flags when encoding JSON. The server expects the same JSON encoding for hash verification.

## Request Headers

Every API request must include these headers:

| Header | Value | Description |
|--------|-------|-------------|
| `Content-Type` | `application/json` | Required for all requests |
| `Cache-Control` | `no-cache` | Prevent caching |
| `apikey` | Your API key | Identifies the API consumer |
| `hash` | Computed hash | HMAC-SHA256 signature |

### Example Headers

```
Content-Type: application/json
Cache-Control: no-cache
apikey: EX_YOUR_API_KEY_HERE
hash: 7e9a1b3c5d2f8a4e6b0c9d1e3f5a7b2c4d6e8f0a...
```

## Nonce

A `nonce` parameter is automatically appended to every request's GET parameters. It is a millisecond-precision timestamp that prevents replay attacks:

```php
$get['nonce'] = (string) round(microtime(true) * 1000);
// Example: "1741687200000"
```

The nonce must be:
- A **string** (all GET params are cast to strings before hashing)
- **Unique** per request (timestamp ensures this)
- Included in the hash computation

## Common Authentication Errors

| Error | Cause | Fix |
|-------|-------|-----|
| `Invalid hash` | Hash mismatch | Verify JSON encoding flags and param merge order |
| `API key not found` | Wrong or missing `apikey` header | Check the key value and header name (lowercase) |
| `Nonce expired` | Timestamp too old | Ensure server clock is synced (NTP) |
