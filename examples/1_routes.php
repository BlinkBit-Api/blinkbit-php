<?php
/**
 * Example 1: Fetch all available exchange routes.
 *
 * Demonstrates:
 *   - getRoutes()          — list all routes with rates, fees, limits
 *   - getRoute($routeId)   — single route details with required form fields
 *
 * Flow types (determined by from/to asset type):
 *   DEPOSIT:    from=blockchain  to=Wallet    — system generates deposit address
 *   WITHDRAWAL: from=Wallet      to=blockchain — user provides payout address
 *   SWAP:       from=blockchain  to=blockchain — cross-chain or cross-asset exchange
 */

require_once __DIR__ . '/../src/BlinkBitAPI.php';
$config = require __DIR__ . '/../config.php';

$api = new BlinkBitAPI($config['apiUrl'], $config['apiKey'], $config['apiSecret']);

echo "=== Example 1: Available exchange routes ===" . PHP_EOL;
echo str_repeat('=', 80) . PHP_EOL;

try {
    // Step 1: Get all routes
    $routes = $api->getRoutes();

    echo "Found " . count($routes) . " route(s). Fetching field details..." . PHP_EOL . PHP_EOL;

    $summary = [];

    foreach ($routes as $i => $route) {
        $routeId    = $route['routeId'] ?? 'N/A';
        $fromName   = $route['from']['name'] ?? '?';
        $fromSymbol = $route['from']['symbol'] ?? '?';
        $fromMin    = $route['from']['min'] ?? '?';
        $fromMax    = $route['from']['max'] ?? '?';
        $toName     = $route['to']['name'] ?? '?';
        $toSymbol   = $route['to']['symbol'] ?? '?';
        $toPayout   = $route['to']['payoutEnabled'] ?? false;
        $rateFull   = $route['rate']['rateFullNumber'] ?? '?';
        $fee        = $route['rate']['outFeeAmount'] ?? '?';
        $autoPayout = $route['isAutoPayout'] ?? false;

        $isFromWallet = (strtolower($fromSymbol) === 'wallet');
        $isToWallet   = (strtolower($toSymbol) === 'wallet');
        $flowType = $isFromWallet ? 'WITHDRAWAL' : ($isToWallet ? 'DEPOSIT' : 'SWAP');

        // Step 2: Get route details (required fields for order creation)
        $fromFields = $toFields = $routeFields = [];
        try {
            $detail      = $api->getRoute($routeId);
            $fromFields  = $detail['from']['fields']  ?? [];
            $toFields    = $detail['to']['fields']     ?? [];
            $routeFields = $detail['fields']           ?? [];
        } catch (BlinkBitAPIException $e) {
            // continue with empty fields
        }

        echo "--- Route #{$i} " . str_repeat('-', 65) . PHP_EOL;
        echo "  Route ID:     {$routeId}" . PHP_EOL;
        echo "  Flow:         {$flowType}" . PHP_EOL;
        echo "  Direction:    {$fromName} ({$fromSymbol}) -> {$toName} ({$toSymbol})" . PHP_EOL;
        echo "  Rate:         {$rateFull}  |  Fee: {$fee}  |  Min: {$fromMin}  |  Max: {$fromMax}" . PHP_EOL;
        echo "  Auto payout:  " . ($autoPayout ? 'YES' : 'NO')
           . "  |  Payout enabled: " . ($toPayout ? 'YES' : 'NO') . PHP_EOL;

        foreach (['fromFields' => $fromFields, 'toFields' => $toFields, 'routeFields' => $routeFields] as $label => $fields) {
            if (!empty($fields)) {
                echo "  {$label}:" . PHP_EOL;
                foreach ($fields as $f) {
                    $req = !empty($f['required']) ? '*REQUIRED*' : 'optional';
                    echo "    - [{$f['_id']}] \"{$f['name']}\" ({$req})" . PHP_EOL;
                }
            } else {
                echo "  {$label}:     (none)" . PHP_EOL;
            }
        }

        echo PHP_EOL;

        $summary[] = [
            'routeId'     => $routeId,
            'flow'        => $flowType,
            'direction'   => "{$fromName} ({$fromSymbol}) -> {$toName} ({$toSymbol})",
            'rate'        => $rateFull,
            'fee'         => $fee,
            'min'         => $fromMin,
            'max'         => $fromMax,
            'autoPayout'  => $autoPayout,
            'fromFields'  => $fromFields,
            'toFields'    => $toFields,
            'routeFields' => $routeFields,
        ];

        usleep(200000);
    }

    // Summary table
    echo str_repeat('=', 80) . PHP_EOL;
    echo "SUMMARY:" . PHP_EOL;
    echo str_repeat('-', 80) . PHP_EOL;

    foreach ($summary as $i => $r) {
        $fieldsInfo = [];
        foreach (['fromFields' => 'from', 'toFields' => 'to', 'routeFields' => 'route'] as $key => $prefix) {
            foreach ($r[$key] as $f) {
                $fieldsInfo[] = "{$prefix}:{$f['name']}" . (!empty($f['required']) ? '*' : '');
            }
        }
        $fieldsStr = !empty($fieldsInfo) ? implode(', ', $fieldsInfo) : '-';

        echo "  #{$i}  {$r['routeId']}" . PHP_EOL;
        echo "       [{$r['flow']}] {$r['direction']}" . PHP_EOL;
        echo "       Rate: {$r['rate']}  Fee: {$r['fee']}  Min: {$r['min']}  Max: {$r['max']}" . PHP_EOL;
        echo "       Fields: {$fieldsStr}" . PHP_EOL;
        echo PHP_EOL;
    }

} catch (BlinkBitAPIException $e) {
    echo "API error: " . $e->getMessage() . PHP_EOL;
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . PHP_EOL;
}

@mkdir(__DIR__ . '/../output', 0755, true);
file_put_contents(__DIR__ . '/../output/routes.json', json_encode($summary ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "Saved: output/routes.json" . PHP_EOL;
