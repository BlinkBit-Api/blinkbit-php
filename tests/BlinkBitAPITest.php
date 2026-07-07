<?php

use PHPUnit\Framework\TestCase;

final class BlinkBitAPITest extends TestCase
{
    public function testConstructorThrowsWhenRequiredValuesMissing(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BlinkBitAPI('', 'key', 'secret');
    }

    public function testGetRoutesReturnsRoutesFromData(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['routes' => [['id' => 'r1']]];

        $routes = $api->getRoutes();

        $this->assertSame([['id' => 'r1']], $routes);
        $this->assertSame('GET:public/exchanger/route/get', $api->calls[0]['method']);
        $this->assertSame([], $api->calls[0]['param']);
    }

    public function testGetRoutesFallsBackToRawResponseWhenRoutesKeyMissing(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = [['id' => 'r1'], ['id' => 'r2']];

        $routes = $api->getRoutes();

        $this->assertSame([['id' => 'r1'], ['id' => 'r2']], $routes);
    }

    public function testGetRoutePassesIdAsGetParam(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['route' => ['id' => 'route-1']];

        $route = $api->getRoute('route-1');

        $this->assertSame(['id' => 'route-1'], $route);
        $this->assertSame('GET:public/exchanger/route/get/one', $api->calls[0]['method']);
        $this->assertSame(['get' => ['id' => 'route-1']], $api->calls[0]['param']);
    }

    public function testGetRouteFallsBackToRawResponseWhenRouteKeyMissing(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['id' => 'route-raw', 'name' => 'Raw route'];

        $route = $api->getRoute('route-raw');

        $this->assertSame(['id' => 'route-raw', 'name' => 'Raw route'], $route);
    }

    public function testCreateOrderMergesDefaultsWithCustomParams(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['uid' => 'U1'];

        $result = $api->createOrder([
            'routeId' => 'r1',
            'amount' => '100',
            'lang' => 'pl',
            'toValues' => [['key' => 'email', 'value' => 'a@b.pl']],
        ]);

        $this->assertSame(['uid' => 'U1'], $result);
        $this->assertSame('POST:public/exchanger/order/create', $api->calls[0]['method']);
        $this->assertArrayHasKey('post', $api->calls[0]['param']);
        $post = $api->calls[0]['param']['post'];
        $this->assertSame('r1', $post['routeId']);
        $this->assertSame('100', $post['amount']);
        $this->assertSame('pl', $post['lang']);
        $this->assertSame([['key' => 'email', 'value' => 'a@b.pl']], $post['toValues']);
        $this->assertTrue($post['agreement']);
        $this->assertTrue($post['skipPreview']);
        $this->assertInstanceOf(stdClass::class, $post['fromValues']);
        $this->assertSame([], $post['routeValues']);
    }

    public function testCreateOrderAllowsOverridingDefaultFlagsAndFromValues(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['uid' => 'U2'];

        $api->createOrder([
            'routeId' => 'r2',
            'amount' => '200',
            'agreement' => false,
            'skipPreview' => false,
            'fromValues' => [['key' => 'wallet', 'value' => 'abc']],
            'routeValues' => [['_id' => 'x1', 'value' => 'v1']],
        ]);

        $post = $api->calls[0]['param']['post'];
        $this->assertFalse($post['agreement']);
        $this->assertFalse($post['skipPreview']);
        $this->assertSame([['key' => 'wallet', 'value' => 'abc']], $post['fromValues']);
        $this->assertSame([['_id' => 'x1', 'value' => 'v1']], $post['routeValues']);
    }

    public function testGetOrderReturnsOrderKeyWhenPresent(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['order' => ['uid' => 'U1', 'status' => 'new']];

        $order = $api->getOrder('U1', 'SECRET');

        $this->assertSame(['uid' => 'U1', 'status' => 'new'], $order);
        $this->assertSame('GET:public/exchanger/order/get', $api->calls[0]['method']);
        $this->assertSame(
            ['get' => ['orderUID' => 'U1', 'orderSecret' => 'SECRET']],
            $api->calls[0]['param']
        );
    }

    public function testGetOrderFallsBackToRawResponseWhenOrderKeyMissing(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['uid' => 'U1', 'status' => 'inProgress'];

        $order = $api->getOrder('U1', 'SECRET');

        $this->assertSame(['uid' => 'U1', 'status' => 'inProgress'], $order);
    }

    public function testUpdateOrderStatusBuildsCorrectPayload(): void
    {
        $api = new BlinkBitAPITestDouble();
        $api->nextResponse = ['ok' => 1];

        $result = $api->updateOrderStatus('U1', 'SECRET', 'confirmed');

        $this->assertSame(['ok' => 1], $result);
        $this->assertSame('PUT:public/exchanger/order/update-status', $api->calls[0]['method']);
        $this->assertSame(
            ['post' => ['orderUID' => 'U1', 'orderSecret' => 'SECRET', 'status' => 'confirmed']],
            $api->calls[0]['param']
        );
    }

    public function testFinalStatusCheckerWorksForFinalAndNonFinalStatuses(): void
    {
        $this->assertTrue(BlinkBitAPI::isFinalStatus('done'));
        $this->assertTrue(BlinkBitAPI::isFinalStatus('RETURNED'));
        $this->assertFalse(BlinkBitAPI::isFinalStatus('waitPayment'));
    }

    public function testEstimateOutputAmountUsesRateFeeAndDecimals(): void
    {
        $route = [
            'rate' => [
                'rateFullNumber' => '2',
                'outFeeAmount' => '0.5',
            ],
            'to' => [
                'decimal' => 3,
            ],
        ];

        $estimated = BlinkBitAPI::estimateOutputAmount('10', $route);

        $this->assertSame('4.500', $estimated);
    }

    public function testEstimateOutputAmountSupportsFlatRateAndFeeRouteShape(): void
    {
        $route = [
            'rate' => 4,
            'fee' => 0.125,
        ];

        $estimated = BlinkBitAPI::estimateOutputAmount(2, $route, 4);

        $this->assertSame('0.3750', $estimated);
    }

    public function testEstimateOutputAmountSupportsManualDecimalsOverride(): void
    {
        $route = [
            'rate' => ['rateFullNumber' => 3],
            'fee' => 0,
        ];

        $estimated = BlinkBitAPI::estimateOutputAmount(1, $route, 2);

        $this->assertSame('0.33', $estimated);
    }

    public function testEstimateOutputAmountThrowsWhenDecimalsMissingAndNotOverridden(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BlinkBitAPI::estimateOutputAmount(10, ['rate' => ['rateFullNumber' => 2]], null);
    }

    public function testEstimateOutputAmountNeverReturnsNegativeValue(): void
    {
        $route = [
            'rate' => 1,
            'fee' => 100,
        ];

        $estimated = BlinkBitAPI::estimateOutputAmount(1, $route, 2);

        $this->assertSame('0.00', $estimated);
    }

    public function testGetDepositAddressAndConfirmationsExtraction(): void
    {
        $order = [
            'route' => [
                'from' => [
                    'paymentDetails' => [
                        'merchant' => [
                            'data' => [
                                'merchantData' => [
                                    'walletAddr' => '1ABC',
                                    'confirmationsNeed' => '6',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->assertSame('1ABC', BlinkBitAPI::getDepositAddress($order));
        $this->assertSame(6, BlinkBitAPI::getRequiredConfirmations($order));
    }

    public function testGetDepositAddressReturnsNullWhenPathMissing(): void
    {
        $this->assertNull(BlinkBitAPI::getDepositAddress([]));
    }

    public function testGetRequiredConfirmationsReturnsNullWhenPathMissing(): void
    {
        $this->assertNull(BlinkBitAPI::getRequiredConfirmations([]));
    }

    public function testGetPaymentUrlAndOrderUrlBuildPublicLinks(): void
    {
        $api = new BlinkBitAPI('https://host.example/service/api/v1', 'key', 'secret');

        $paymentUrl = $api->getPaymentUrl('U1', 'S1', 'pl');
        $orderUrl = $api->getOrderUrl('U1', 'S1', 'en');

        $this->assertSame('https://host.example/pl/payment/U1/S1', $paymentUrl);
        $this->assertSame('https://host.example/en/order/U1/S1', $orderUrl);
    }

    public function testUrlHelpersHandleApiUrlWithTrailingSlash(): void
    {
        $api = new BlinkBitAPI('https://host.example/service/api/v1/', 'key', 'secret');

        $paymentUrl = $api->getPaymentUrl('U2', 'S2');
        $orderUrl = $api->getOrderUrl('U2', 'S2', 'pl');

        $this->assertSame('https://host.example/en/payment/U2/S2', $paymentUrl);
        $this->assertSame('https://host.example/pl/order/U2/S2', $orderUrl);
    }

    public function testParseMethodParsesVerbAndEndpointAndUsesPostByDefault(): void
    {
        $api = new BlinkBitAPI('https://host.example/service/api/v1/', 'key', 'secret');
        $method = new ReflectionMethod(BlinkBitAPI::class, 'parseMethod');
        $method->setAccessible(true);

        $explicit = $method->invoke($api, 'get:public/exchanger/route/get');
        $default = $method->invoke($api, 'public/exchanger/order/create');

        $this->assertSame(['GET', 'public/exchanger/route/get'], $explicit);
        $this->assertSame(['POST', 'public/exchanger/order/create'], $default);
    }

    public function testGenerateHashUsesMergedGetPostAndSecret(): void
    {
        $api = new BlinkBitAPI('https://host.example/service/api/v1/', 'key', 'secret123');
        $method = new ReflectionMethod(BlinkBitAPI::class, 'generateHash');
        $method->setAccessible(true);

        $get = ['nonce' => '100', 'id' => 'abc'];
        $post = ['amount' => '10'];
        $actual = $method->invoke($api, $get, $post);

        $json = json_encode(array_merge($get, $post), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $checksum = hash('sha256', $json);
        $expected = hash('sha256', $checksum . 'secret123');

        $this->assertSame($expected, $actual);
    }

    public function testParseIpnPayloadParsesFormUrlencodedBody(): void
    {
        $rawBody = 'orderUID=3701&orderId=abc123&newStatus=deleted&hash=deadbeef';
        $params = BlinkBitAPI::parseIpnPayload($rawBody);

        $this->assertSame('3701', $params['orderUID']);
        $this->assertSame('abc123', $params['orderId']);
        $this->assertSame('deleted', $params['newStatus']);
        $this->assertSame('deadbeef', $params['hash']);
    }

    public function testComputeIpnHashMatchesProductionFormat(): void
    {
        $params = [
            'orderId'   => '6a4ce41f172706d96ce373db',
            'newStatus' => 'deleted',
            'inAmount'  => '6.04',
            'outAmount' => '5',
            'xml_from'  => 'USDTERC20',
            'xml_to'    => 'USDT_wallet',
            'timestamp' => '1783424047131',
        ];
        $ipnSecret = 'e2e-test-1783424024-secret';

        $hash = BlinkBitAPI::computeIpnHash($params, $ipnSecret);

        $this->assertSame(
            '279f9ec6cbc4337a711c0382a0461de094280689d127cf875456449b6b61a112',
            $hash
        );
    }

    public function testVerifyIpnSignatureAcceptsValidProductionPayload(): void
    {
        $params = [
            'orderUID'  => '3701',
            'orderId'   => '6a4ce41f172706d96ce373db',
            'newStatus' => 'deleted',
            'oldStatus' => 'waitPayment',
            'inAmount'  => '6.04',
            'outAmount' => '5',
            'xml_from'  => 'USDTERC20',
            'xml_to'    => 'USDT_wallet',
            'timestamp' => '1783424047131',
            'hash'      => '279f9ec6cbc4337a711c0382a0461de094280689d127cf875456449b6b61a112',
        ];

        $this->assertTrue(
            BlinkBitAPI::verifyIpnSignature($params, 'e2e-test-1783424024-secret')
        );
    }

    public function testVerifyIpnSignatureRejectsInvalidHash(): void
    {
        $params = [
            'orderId'   => '6a4ce41f172706d96ce373db',
            'newStatus' => 'deleted',
            'inAmount'  => '6.04',
            'outAmount' => '5',
            'xml_from'  => 'USDTERC20',
            'xml_to'    => 'USDT_wallet',
            'timestamp' => '1783424047131',
            'hash'      => 'invalid',
        ];

        $this->assertFalse(
            BlinkBitAPI::verifyIpnSignature($params, 'e2e-test-1783424024-secret')
        );
    }

    public function testComputeIpnHashThrowsWhenRequiredFieldMissing(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BlinkBitAPI::computeIpnHash(['orderId' => 'abc'], 'secret');
    }
}

final class BlinkBitAPIExceptionTest extends TestCase
{
    public function testExceptionStoresErrorPayload(): void
    {
        $payload = ['message' => 'Invalid order', 'code' => 'E_ORDER'];
        $exception = new BlinkBitAPIException('API error', $payload);

        $this->assertSame('API error', $exception->getMessage());
        $this->assertSame($payload, $exception->getErrorData());
    }
}

class BlinkBitAPITestDouble extends BlinkBitAPI
{
    public array $calls = [];
    public array $nextResponse = [];

    public function __construct()
    {
        parent::__construct('https://example.com/service/api/v1/', 'test-key', 'test-secret');
    }

    public function request(string $method, array $param = []): array
    {
        $this->calls[] = [
            'method' => $method,
            'param' => $param,
        ];

        return $this->nextResponse;
    }
}
