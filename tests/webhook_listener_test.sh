#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

IPN_SECRET="c85050b9-531a-4a90-b48d-e3501f39028e"
PORT=8765

PARAMS=(
  "orderUID=1668"
  "orderId=6a4ce41f172706d96ce373db"
  "newStatus=inProgress"
  "oldStatus=waitPayment"
  "inAmount=10"
  "outAmount=9.5"
  "xml_from=USDTERC20"
  "xml_to=USDT_wallet"
  "timestamp=1783424047131"
)

BODY="$(IFS='&'; echo "${PARAMS[*]}")"
HASH="$(php -r '
require "src/BlinkBitAPI.php";
$params = [];
parse_str($argv[1], $params);
echo BlinkBitAPI::computeIpnHash($params, $argv[2]);
' "$BODY" "$IPN_SECRET")"
BODY_WITH_HASH="${BODY}&hash=${HASH}"

echo "Expected hash: $HASH"

sed "s/^\$ipnSecret = '__YOUR_IPN_SECRET__';/\$ipnSecret = '$IPN_SECRET';/" examples/webhook_listener.php > examples/.webhook_test_listener.php

rm -f output/webhook_log.txt output/webhook_*.json
mkdir -p output

php -S "127.0.0.1:$PORT" -t examples examples/.webhook_test_listener.php >/tmp/webhook_server.log 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true; rm -f examples/.webhook_test_listener.php' EXIT

sleep 1

echo "--- Sending production-format IPN ---"
HTTP_CODE="$(curl -s -o /tmp/webhook_response.txt -w '%{http_code}' -X POST "http://127.0.0.1:$PORT/" \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "$BODY_WITH_HASH")"
echo "HTTP $HTTP_CODE"
cat /tmp/webhook_response.txt
echo

echo "--- Webhook log ---"
cat output/webhook_log.txt

if [[ "$HTTP_CODE" != "200" ]]; then
  echo "FAIL: expected HTTP 200 for valid IPN"
  exit 1
fi

if ! grep -q "Valid: YES" output/webhook_log.txt; then
  echo "FAIL: production-format IPN verification did not pass"
  exit 1
fi

echo "PASS: production-format IPN verification works"

echo
echo "--- Sending IPN with invalid hash ---"
rm -f output/webhook_log.txt
HTTP_CODE="$(curl -s -o /tmp/webhook_response.txt -w '%{http_code}' -X POST "http://127.0.0.1:$PORT/" \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "${BODY}&hash=invalid")"
echo "HTTP $HTTP_CODE"

if [[ "$HTTP_CODE" != "403" ]]; then
  echo "FAIL: expected HTTP 403 for invalid hash"
  exit 1
fi

echo "PASS: invalid IPN rejected with 403"
