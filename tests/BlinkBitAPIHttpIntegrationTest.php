<?php

use PHPUnit\Framework\TestCase;

final class BlinkBitAPIHttpIntegrationTest extends TestCase
{
    /** @var resource|null */
    private static $serverProcess = null;
    private static int $serverPort = 0;

    public static function setUpBeforeClass(): void
    {
        self::$serverPort = self::findFreePort();
        $routerPath = __DIR__ . '/fixtures/mock_api_router.php';

        $command = escapeshellarg(PHP_BINARY)
            . ' -S 127.0.0.1:' . self::$serverPort
            . ' ' . escapeshellarg($routerPath);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', self::serverLogPath(), 'a'],
            2 => ['file', self::serverLogPath(), 'a'],
        ];

        self::$serverProcess = proc_open($command, $descriptors, $pipes, __DIR__);

        if (!is_resource(self::$serverProcess)) {
            self::fail('Cannot start local mock HTTP server for integration tests.');
        }

        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        self::waitUntilServerIsReady();
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProcess)) {
            proc_terminate(self::$serverProcess);
            proc_close(self::$serverProcess);
            self::$serverProcess = null;
        }
    }

    public function testRequestReturnsDataWhenSuccessEnvelopeIsReturned(): void
    {
        $api = $this->buildApiClient();

        $response = $api->request('GET:mock/request', [
            'get' => ['scenario' => 'success-data'],
        ]);

        $this->assertSame(['foo' => 'bar'], $response);
    }

    public function testRequestReturnsResultWhenResultEnvelopeIsReturned(): void
    {
        $api = $this->buildApiClient();

        $response = $api->request('GET:mock/request', [
            'get' => ['scenario' => 'result'],
        ]);

        $this->assertSame(['ok' => 1, 'status' => 'confirmed'], $response);
    }

    public function testRequestThrowsBlinkBitApiExceptionOnApiErrorEnvelope(): void
    {
        $api = $this->buildApiClient();

        try {
            $api->request('GET:mock/request', [
                'get' => ['scenario' => 'error'],
            ]);
            $this->fail('Expected BlinkBitAPIException was not thrown.');
        } catch (BlinkBitAPIException $e) {
            $this->assertStringContainsString('API error: Bad request', $e->getMessage());
            $this->assertSame('E_BAD_REQUEST', $e->getErrorData()['code']);
        }
    }

    public function testRequestThrowsRuntimeExceptionOnNon200StatusCode(): void
    {
        $api = $this->buildApiClient();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 500');

        $api->request('GET:mock/request', [
            'get' => ['scenario' => 'http-500'],
        ]);
    }

    public function testRequestThrowsRuntimeExceptionOnInvalidJsonBody(): void
    {
        $api = $this->buildApiClient();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid JSON');

        $api->request('GET:mock/request', [
            'get' => ['scenario' => 'invalid-json'],
        ]);
    }

    public function testRequestConvertsGetToStringsAndSkipsPostForGet(): void
    {
        $api = $this->buildApiClient();

        $response = $api->request('GET:mock/request', [
            'get' => [
                'scenario' => 'echo',
                'id' => 123,
                'asset' => ['btc', 7],
            ],
            'post' => ['must_not_be_sent' => true],
        ]);

        $this->assertSame('GET', $response['request']['method']);
        $this->assertSame('123', $response['request']['query']['id']);
        $this->assertSame(['btc', '7'], $response['request']['query']['asset']);
        $this->assertSame('', $response['request']['rawBody']);
    }

    public function testConfirmWalletPaymentReturnsResultWhenOk(): void
    {
        $api = $this->buildApiClient();

        $response = $api->confirmWalletPayment('ok');

        $this->assertSame(1, $response['ok']);
        $this->assertSame('confirmed', $response['message']);
    }

    public function testConfirmWalletPaymentThrowsBlinkBitApiExceptionOnResultError(): void
    {
        $api = $this->buildApiClient();
        $this->expectException(BlinkBitAPIException::class);
        $this->expectExceptionMessage('Wallet payment error: Wallet denied');

        $api->confirmWalletPayment('result_error');
    }

    public function testConfirmWalletPaymentThrowsRuntimeExceptionOnInvalidJson(): void
    {
        $api = $this->buildApiClient();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid JSON');

        $api->confirmWalletPayment('invalid_json');
    }

    private function buildApiClient(): BlinkBitAPI
    {
        return new BlinkBitAPI(
            'http://127.0.0.1:' . self::$serverPort . '/service/api/v1/',
            'test-key',
            'test-secret'
        );
    }

    private static function findFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            self::fail("Cannot allocate random local port: {$errstr}");
        }

        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $parts = explode(':', (string) $address);

        return (int) end($parts);
    }

    private static function waitUntilServerIsReady(): void
    {
        $url = 'http://127.0.0.1:' . self::$serverPort . '/health';

        $attempts = 30;
        for ($i = 0; $i < $attempts; $i++) {
            $response = @file_get_contents($url);
            if ($response === 'ok') {
                return;
            }
            usleep(100000);
        }

        self::fail('Mock HTTP server did not start in time. Check tests/.mock-http-server.log');
    }

    private static function serverLogPath(): string
    {
        return __DIR__ . '/.mock-http-server.log';
    }
}
