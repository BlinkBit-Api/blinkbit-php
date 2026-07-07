<?php

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';
$query = [];
parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$rawBody = file_get_contents('php://input') ?: '';

if ($path === '/health') {
    http_response_code(200);
    header('Content-Type: text/plain');
    echo 'ok';
    return;
}

if ($path === '/service/merchant_call/internal_balance/url_confirm_pay') {
    $json = json_decode($rawBody, true);
    $orderId = $json['order_id'] ?? '';

    header('Content-Type: application/json');
    http_response_code(200);

    if ($orderId === 'ok') {
        echo json_encode([
            'result' => [
                'ok' => 1,
                'message' => 'confirmed',
            ],
        ]);
        return;
    }

    if ($orderId === 'result_error') {
        echo json_encode([
            'result' => [
                'error' => [
                    'message' => 'Wallet denied',
                    'code' => 'E_WALLET_DENIED',
                ],
            ],
        ]);
        return;
    }

    if ($orderId === 'invalid_json') {
        echo '{invalid json';
        return;
    }

    echo json_encode([
        'error' => [
            'message' => 'Unknown order id',
            'code' => 'E_UNKNOWN_ORDER',
        ],
    ]);
    return;
}

if ($path === '/service/api/v1/mock/request') {
    $scenario = $query['scenario'] ?? 'result';

    if ($scenario === 'http-500') {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'server exploded']);
        return;
    }

    if ($scenario === 'invalid-json') {
        http_response_code(200);
        header('Content-Type: application/json');
        echo '{broken';
        return;
    }

    http_response_code(200);
    header('Content-Type: application/json');

    if ($scenario === 'success-data') {
        echo json_encode([
            'success' => true,
            'data' => ['foo' => 'bar'],
        ]);
        return;
    }

    if ($scenario === 'error') {
        echo json_encode([
            'error' => [
                'message' => 'Bad request',
                'code' => 'E_BAD_REQUEST',
            ],
        ]);
        return;
    }

    if ($scenario === 'echo') {
        echo json_encode([
            'result' => [
                'request' => [
                    'method' => $method,
                    'query' => $query,
                    'rawBody' => $rawBody,
                ],
            ],
        ]);
        return;
    }

    echo json_encode([
        'result' => [
            'ok' => 1,
            'status' => 'confirmed',
        ],
    ]);
    return;
}

http_response_code(404);
header('Content-Type: application/json');
echo json_encode(['error' => 'not found', 'path' => $path]);
