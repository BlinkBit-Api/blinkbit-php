<?php

require_once __DIR__ . '/BlinkBitAPIException.php';

/**
 * BlinkBit REST API Client (PHP SDK)
 *
 * Provides typed methods for the BlinkBit exchange platform API.
 *
 * Authentication: HMAC-SHA256 signature with nonce (ms timestamp).
 *   1. Merge all GET + POST params into one JSON object
 *   2. checksum = SHA256(json)
 *   3. hash     = SHA256(checksum + apiSecret)
 *
 * Usage:
 *   $api = new BlinkBitAPI($url, $key, $secret);
 *   $routes = $api->getRoutes();
 *   $order  = $api->createOrder([...]);
 *   $status = $api->getOrder($uid, $secret);
 */
class BlinkBitAPI
{
    private string $apiUrl;
    private string $apiKey;
    private string $apiSecret;

    public function __construct(string $apiUrl, string $apiKey, string $apiSecret)
    {
        if (empty($apiUrl) || empty($apiKey) || empty($apiSecret)) {
            throw new InvalidArgumentException('apiUrl, apiKey and apiSecret are required');
        }

        $this->apiUrl    = rtrim($apiUrl, '/') . '/';
        $this->apiKey    = $apiKey;
        $this->apiSecret = $apiSecret;
    }

    // =========================================================================
    //  ROUTES
    // =========================================================================

    /**
     * Get all available exchange routes.
     *
     * @return array List of route objects with from/to assets, rates, fees, limits.
     * @throws BlinkBitAPIException
     */
    public function getRoutes(): array
    {
        $data = $this->request('GET:public/exchanger/route/get');
        return $data['routes'] ?? $data;
    }

    /**
     * Get single route details including required form fields.
     *
     * Returns fromFields, toFields, and routeFields arrays that describe
     * which parameters are required/optional when creating an order.
     *
     * @param string $routeId  Route ID from getRoutes()
     * @return array           Route object with fields metadata.
     * @throws BlinkBitAPIException
     */
    public function getRoute(string $routeId): array
    {
        $data = $this->request('GET:public/exchanger/route/get/one', [
            'get' => ['id' => $routeId],
        ]);
        return $data['route'] ?? $data;
    }

    // =========================================================================
    //  ORDERS
    // =========================================================================

    /**
     * Create a new exchange order.
     *
     * @param array $params {
     *   @type string $routeId      Route ID (required)
     *   @type string $amount       Exchange amount (required)
     *   @type array  $toValues     Destination fields: [["key"=>"email","value"=>"..."], ...]
     *   @type mixed  $fromValues   Source fields (stdClass for empty, or array of key/value)
     *   @type array  $routeValues  Route-specific fields: [["_id"=>"mongoId","value"=>"..."], ...]
     *   @type array  $extraData    Merchant metadata object, e.g.
     *                              ["buyer_info" => ["name" => "...", "email" => "...", "address1" => "...", ...]]
     *                              buyer_info must be a nested object (UniPayment format), not a JSON string.
     *   @type bool   $agreement    Terms acceptance (default: true)
     *   @type bool   $skipPreview  Skip preview step (default: true)
     *   @type string $lang         Language code (default: "en")
     * }
     * @return array Created order object (uid, rid, secret, status, etc.)
     * @throws BlinkBitAPIException
     */
    public function createOrder(array $params): array
    {
        $defaults = [
            'fromValues'  => new \stdClass(),
            'toValues'    => [],
            'routeValues' => [],
            'agreement'   => true,
            'skipPreview' => true,
            'lang'        => 'en',
        ];

        return $this->request('POST:public/exchanger/order/create', [
            'post' => array_merge($defaults, $params),
        ]);
    }

    /**
     * Retrieve current order details (status, amounts, deposit address, etc.).
     *
     * Deposit address path in response:
     *   route.from.paymentDetails.merchant.data.merchantData.walletAddr
     *
     * @param string $orderUID    Order UID (uid or rid from createOrder response)
     * @param string $orderSecret Order secret from createOrder response
     * @return array              Order object
     * @throws BlinkBitAPIException
     */
    public function getOrder(string $orderUID, string $orderSecret): array
    {
        $data = $this->request('GET:public/exchanger/order/get', [
            'get' => [
                'orderUID'    => $orderUID,
                'orderSecret' => $orderSecret,
            ],
        ]);
        return $data['order'] ?? $data;
    }

    /**
     * Update order status (e.g. confirm a preview order).
     *
     * @param string $orderUID    Order UID
     * @param string $orderSecret Order secret
     * @param string $status      New status: waitPayment, inProgress, or deleted
     * @return array              Updated order object
     * @throws BlinkBitAPIException
     */
    public function updateOrderStatus(string $orderUID, string $orderSecret, string $status): array
    {
        return $this->request('PUT:public/exchanger/order/update-status', [
            'post' => [
                'orderUID'    => $orderUID,
                'orderSecret' => $orderSecret,
                'status'      => $status,
            ],
        ]);
    }

    /**
     * Confirm wallet payment for a withdrawal order.
     *
     * For withdrawal orders (Wallet -> Blockchain), this triggers the
     * internal wallet debit — equivalent to clicking "Pay from my wallet" in UI.
     *
     * Endpoint: POST /service/merchant_call/internal_balance/url_confirm_pay
     * (outside /api/v1/ namespace, but uses the same HMAC authentication)
     *
     * @param string $orderId  MongoDB _id of the order (from createOrder() response "_id" field)
     * @return array           Result with ok=1 and confirmation message
     * @throws BlinkBitAPIException on API-level errors
     * @throws RuntimeException on transport errors
     */
    public function confirmWalletPayment(string $orderId): array
    {
        $serviceBase = preg_replace('#/api/v1/?$#', '/', rtrim($this->apiUrl, '/'));
        $endpoint    = 'merchant_call/internal_balance/url_confirm_pay';
        $url         = $serviceBase . $endpoint;

        $post = ['order_id' => $orderId];
        $get  = ['nonce' => (string) round(microtime(true) * 1000)];

        $hash = $this->generateHash($get, $post);
        $url .= '?' . http_build_query($get);

        $headers = [
            'Content-Type: application/json',
            'Cache-Control: no-cache',
            'apikey: ' . $this->apiKey,
            'hash: ' . $hash,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($post, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response   = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError  = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new \RuntimeException("cURL error: {$curlError}");
        }

        $body = json_decode($response, true);

        if ($body === null && json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException("Invalid JSON (HTTP {$statusCode}): " . substr($response, 0, 500));
        }

        if (isset($body['result']['ok']) && $body['result']['ok'] === 1) {
            return $body['result'];
        }

        if (isset($body['result']['error'])) {
            $msg = $body['result']['error']['message'] ?? json_encode($body['result']['error']);
            throw new BlinkBitAPIException("Wallet payment error: {$msg}", $body['result']['error']);
        }

        if (isset($body['error'])) {
            $msg = $body['error']['message'] ?? json_encode($body['error']);
            throw new BlinkBitAPIException("Wallet payment error: {$msg}", $body['error']);
        }

        return $body;
    }

    /**
     * Generate the payment page URL for an order.
     *
     * For withdrawal orders (Wallet -> Blockchain), the user must confirm
     * the wallet debit via this page ("Pay from my wallet" button).
     * Redirect the user to this URL after creating a withdrawal order.
     *
     * @param int|string $orderUID  Order UID from createOrder()
     * @param string $orderSecret   Order secret from createOrder()
     * @param string $lang          Language code (default: "en")
     * @return string               Full payment page URL
     */
    public function getPaymentUrl($orderUID, string $orderSecret, string $lang = 'en'): string
    {
        $baseUrl = preg_replace('#/service/api/v1/?$#', '', rtrim($this->apiUrl, '/'));
        return "{$baseUrl}/{$lang}/payment/{$orderUID}/{$orderSecret}";
    }

    /**
     * Generate the order page URL (public order view).
     *
     * @param int|string $orderUID  Order UID from createOrder()
     * @param string $orderSecret   Order secret from createOrder()
     * @param string $lang          Language code (default: "en")
     * @return string               Full order page URL
     */
    public function getOrderUrl($orderUID, string $orderSecret, string $lang = 'en'): string
    {
        $baseUrl = preg_replace('#/service/api/v1/?$#', '', rtrim($this->apiUrl, '/'));
        return "{$baseUrl}/{$lang}/order/{$orderUID}/{$orderSecret}";
    }

    /**
     * Check if an order status is terminal (no further changes expected).
     *
     * Terminal: done, returned, deleted
     * Non-terminal active: new, waitPayment, inProgress, inProgressPayout
     * Non-terminal error: errorPayment, errorPayout (awaiting resolution)
     * Non-terminal frozen: hold (manual review required)
     *
     * @param string $status  Order status string
     * @return bool
     */
    public static function isFinalStatus(string $status): bool
    {
        return in_array(strtolower($status), [
            'done', 'returned', 'deleted',
        ], true);
    }

    /**
     * Parse an IPN/webhook POST body (application/x-www-form-urlencoded).
     *
     * @param string $rawBody Raw request body from php://input
     * @return array          Parsed IPN fields
     */
    public static function parseIpnPayload(string $rawBody): array
    {
        $params = [];
        parse_str($rawBody, $params);

        return $params;
    }

    /**
     * Compute the IPN checksum for webhook verification.
     *
     * Hash = SHA256(orderId:newStatus:inAmount:outAmount:xml_from:xml_to:timestamp:ipnSecret)
     *
     * @param array  $params    Parsed IPN payload (hash field is ignored if present)
     * @param string $ipnSecret Same secret passed to createOrder()
     * @return string           Hex-encoded SHA256 hash
     */
    public static function computeIpnHash(array $params, string $ipnSecret): string
    {
        $required = ['orderId', 'newStatus', 'inAmount', 'outAmount', 'xml_from', 'xml_to', 'timestamp'];
        foreach ($required as $key) {
            if (!array_key_exists($key, $params)) {
                throw new InvalidArgumentException("Missing IPN field: {$key}");
            }
        }

        $stringForHash = implode(':', [
            (string) $params['orderId'],
            (string) $params['newStatus'],
            (string) $params['inAmount'],
            (string) $params['outAmount'],
            (string) $params['xml_from'],
            (string) $params['xml_to'],
            (string) $params['timestamp'],
            $ipnSecret,
        ]);

        return hash('sha256', $stringForHash);
    }

    /**
     * Verify an IPN/webhook signature.
     *
     * @param array  $params    Parsed IPN payload (must include hash field)
     * @param string $ipnSecret Same secret passed to createOrder()
     */
    public static function verifyIpnSignature(array $params, string $ipnSecret): bool
    {
        $receivedHash = (string) ($params['hash'] ?? '');
        if ($receivedHash === '' || $ipnSecret === '') {
            return false;
        }

        return hash_equals(self::computeIpnHash($params, $ipnSecret), $receivedHash);
    }

    /**
     * Estimate the expected output amount for a given input amount.
     *
     * Formula: outAmount = inAmount / rateFullNumber - outFeeAmount
     * Precision is auto-detected from route.to.decimal.
     *
     * Note: This is a client-side estimation. The actual outAmount is
     * calculated server-side and returned in the createOrder() response.
     *
     * @param float|string $inAmount  Input amount
     * @param array        $route     Route object from getRoutes() or getRoute()
     * @param int|null     $decimals  Override rounding precision (null = auto from route)
     * @return string                 Estimated output amount
     */
    public static function estimateOutputAmount($inAmount, array $route, ?int $decimals = null): string
    {
        $rate = (float) ($route['rate']['rateFullNumber'] ?? $route['rate'] ?? 1);
        $fee  = (float) ($route['rate']['outFeeAmount']  ?? $route['fee']  ?? 0);
        $dec = $decimals ?? ($route['to']['decimal'] ?? null);
        if ($dec === null) {
            throw new \InvalidArgumentException('Route is missing to.decimal — pass $decimals manually or use a full route object from getRoutes()');
        }
        $dec = (int) $dec;

        $output = (float) $inAmount / $rate - $fee;

        return number_format(max(0, floor($output * pow(10, $dec)) / pow(10, $dec)), $dec, '.', '');
    }

    /**
     * Extract deposit address from order data.
     *
     * @param array $order  Order object from getOrder()
     * @return string|null  Deposit wallet address or null if not available
     */
    public static function getDepositAddress(array $order): ?string
    {
        return $order['route']['from']['paymentDetails']['merchant']['data']['merchantData']['walletAddr'] ?? null;
    }

    /**
     * Extract required confirmations count from order data.
     *
     * @param array $order  Order object from getOrder()
     * @return int|null     Number of confirmations needed or null
     */
    public static function getRequiredConfirmations(array $order): ?int
    {
        $val = $order['route']['from']['paymentDetails']['merchant']['data']['merchantData']['confirmationsNeed'] ?? null;
        return $val !== null ? (int) $val : null;
    }

    // =========================================================================
    //  LOW-LEVEL HTTP
    // =========================================================================

    /**
     * Execute a raw API request.
     *
     * Handles authentication (nonce, hash), JSON encoding, and error parsing.
     * Prefer the typed methods above. Use this only for endpoints not yet wrapped.
     *
     * @param string $method  "HTTP_METHOD:endpoint" e.g. "GET:public/exchanger/route/get"
     * @param array  $param   ['get' => [...], 'post' => [...]]
     * @return array          Parsed response data
     * @throws BlinkBitAPIException on API errors
     * @throws RuntimeException on transport/parse errors
     */
    public function request(string $method, array $param = []): array
    {
        $get  = $param['get']  ?? [];
        $post = $param['post'] ?? [];

        [$httpMethod, $endpoint] = $this->parseMethod($method);

        $get['nonce'] = (string) round(microtime(true) * 1000);

        foreach ($get as &$value) {
            $value = is_array($value) ? array_map('strval', $value) : (string) $value;
        }
        unset($value);

        if (in_array($httpMethod, ['GET', 'HEAD'], true)) {
            $post = [];
        }

        $hash = $this->generateHash($get, $post);
        $url  = $this->apiUrl . $endpoint . '?' . http_build_query($get);

        $headers = [
            'Content-Type: application/json',
            'Cache-Control: no-cache',
            'apikey: ' . $this->apiKey,
            'hash: ' . $hash,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => $httpMethod,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if (!in_array($httpMethod, ['GET', 'HEAD'], true) && !empty($post)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        $response   = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError  = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException("cURL error: {$curlError}");
        }

        if ($statusCode !== 200) {
            throw new RuntimeException("HTTP {$statusCode}: {$response}");
        }

        $body = json_decode($response, true);
        if ($body === null && json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Invalid JSON: ' . json_last_error_msg() . ' | Raw: ' . substr($response, 0, 500));
        }

        if (!empty($body['success']) && isset($body['data'])) {
            return $body['data'];
        }
        if (isset($body['result'])) {
            return $body['result'];
        }
        if (isset($body['error'])) {
            $msg = $body['error']['message'] ?? json_encode($body['error']);
            throw new BlinkBitAPIException("API error: {$msg}", $body['error']);
        }

        return $body;
    }

    // =========================================================================
    //  INTERNALS
    // =========================================================================

    private function generateHash(array $get, array $post): string
    {
        $merged   = array_merge($get, $post);
        $json     = json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $checksum = hash('sha256', $json);

        return hash('sha256', $checksum . $this->apiSecret);
    }

    private function parseMethod(string $method): array
    {
        $parts = explode(':', $method, 2);
        if (count($parts) === 2) {
            return [strtoupper($parts[0]), $parts[1]];
        }
        return ['POST', $parts[0]];
    }
}
