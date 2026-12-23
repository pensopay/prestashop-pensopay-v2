#!/usr/bin/env bash
#
# Order-flow test: drives order creation and callback handling in a running shop and checks the race cases: one order
# per cart, in whatever order the callbacks, the return page and the cancel page arrive.
#
#   .github/scripts/order-flow-test.sh ps81
#
# The module must be installed. Each scenario uses its own cart. tests/Shop/harness.php runs inside the shop: it seeds
# carts and payment attempts, and runs the classes that call the pensopay API against a mocked API. Callbacks are real,
# signed HTTP requests.
#
# No pensopay API key is set during the run, so nothing reaches the real API. The settings the test changes are put
# back on exit. Source this file to use its helpers without running the scenarios.

set -euo pipefail

SVC="${1:-}"
# shellcheck source=.github/scripts/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

PRIVATE_KEY="order-flow-test-private-key"
CALLBACK_URL="http://127.0.0.1:$PORT/index.php?fc=module&module=${MODULE}&controller=callback"
# Well below CartLock's 10 second timeout, so the queued contenders still get the lock.
HOLD_SECONDS=5
# The settings the test changes, as an SQL list. Saved to BACKUP_TABLE and restored on exit.
SAVED_SETTINGS="'PENSOPAY_PRIVATE_KEY', 'PENSOPAY_LOG_LEVEL', 'PENSOPAY_API_KEY'"
BACKUP_TABLE="ps_pensopay_order_flow_backup"

# --- Harness and callbacks

# Runs a harness command and prints its RESULT line.
harness() {
  local output status=0 result
  output="$(shop_exec php "modules/$MODULE/tests/Shop/harness.php" "$@" 2>&1)" || status=$?
  result="$(sed -n 's/^RESULT //p' <<<"$output" | tail -n 1)"
  if [ "$status" -ne 0 ] || [ -z "$result" ]; then
    echo "$output" >&2
    fail "harness $* exited with $status"
  fi
  printf '%s\n' "$result"
}

# Prints a field of a JSON object. Args: json, jq path such as .cart_id
field() { jq -r "$2" <<<"$1"; }

# POSTs a signed callback body and prints the HTTP status.
post_callback() {
  local signature
  signature="$(printf '%s' "$1" | openssl dgst -sha256 -hmac "$PRIVATE_KEY" | sed 's/^.*= //')"
  curl -s -o /dev/null -w '%{http_code}' -H "Host: localhost:$PORT" -H 'Content-Type: application/json' \
    -H "Pensopay-Signature: $signature" --data-binary "$1" "$CALLBACK_URL"
}

# Sends payment.<state> and fails unless the endpoint answers 200. Args: state, payment ID, harness options.
send_callback() {
  local body code
  body="$(harness callback-body "$@")"
  code="$(post_callback "$body")"
  [ "$code" = "200" ] || fail "payment.$1 callback for payment $2: expected HTTP 200, got $code"
}

# --- Shop state

config_get() { sql "SELECT value FROM ps_configuration WHERE name = '$1' LIMIT 1"; }
config_set() {
  sql "DELETE FROM ps_configuration WHERE name = '$1';
       INSERT INTO ps_configuration (name, value, date_add, date_upd) VALUES ('$1', '$2', NOW(), NOW())"
}
config_delete() { sql "DELETE FROM ps_configuration WHERE name = '$1'"; }

order_count() { sql "SELECT COUNT(*) FROM ps_orders WHERE id_cart = $1"; }
order_id() { sql "SELECT id_order FROM ps_orders WHERE id_cart = $1 ORDER BY id_order LIMIT 1"; }
order_state() { sql "SELECT current_state FROM ps_orders WHERE id_cart = $1 ORDER BY id_order LIMIT 1"; }
history_count() { sql "SELECT COUNT(*) FROM ps_order_history WHERE id_order = $1"; }
tx_state() { sql "SELECT state FROM ps_pensopay_transaction WHERE payment_id = $1"; }

# Private notes on the order that contain the text. Args: order ID, text.
note_count() {
  sql "SELECT COUNT(*) FROM ps_customer_message m
       JOIN ps_customer_thread t ON t.id_customer_thread = m.id_customer_thread
       WHERE t.id_order = $1 AND m.private = 1 AND m.message LIKE '%$2%'"
}

# Whether a module log line that mentions the payment matches the extended regex. Args: payment ID, regex.
# grep -E reads all its input, so pipefail sees no SIGPIPE from cat.
log_has() {
  shop_exec sh -c 'cat var/logs/pensopay-*.log 2>/dev/null' | grep -F "$1" | grep -E "$2" >/dev/null
}

# --- Assertions

# Args: what is checked, expected value, actual value.
expect() { [ "$3" = "$2" ] || fail "$1: expected '$2', got '$3'"; }

# Args: what is checked, payment ID, regex.
expect_log() { log_has "$2" "$3" || fail "$1: no log line for payment $2 matches /$3/"; }

# --- Concurrency

PIDS=()

# Starts each argument as a command in the background.
start_all() {
  local cmd
  PIDS=()
  for cmd in "$@"; do
    eval "$cmd" &
    PIDS+=("$!")
  done
}

# Waits for the commands start_all started and fails if any failed.
wait_all() {
  local pid failed=0
  for pid in "${PIDS[@]}"; do
    wait "$pid" || failed=$((failed + 1))
  done
  [ "$failed" -eq 0 ] || fail "$failed of ${#PIDS[@]} parallel commands failed"
}

# Connections waiting in GET_LOCK for the cart's lock. The name ends in "_<cart ID>'".
lock_waiters() {
  sql "SELECT COUNT(*) FROM information_schema.PROCESSLIST
       WHERE INFO LIKE 'SELECT GET_LOCK(%' AND LOCATE('_$1''', INFO) > 0"
}

# Holds the cart's lock, starts every command, and checks that all of them wait for the lock at the same moment
# before it is released: proof that they ran in parallel, not one after the other. Each command must take the lock.
# Args: cart ID, commands.
race() {
  local cart="$1" out holder waiting=0
  shift
  out="$(mktemp)"
  shop_exec php "modules/$MODULE/tests/Shop/harness.php" hold-lock "$cart" "$HOLD_SECONDS" >"$out" 2>&1 &
  holder=$!
  until grep -q '"locked"' "$out"; do
    kill -0 "$holder" 2>/dev/null || { cat "$out" >&2; fail "could not take the lock of cart $cart"; }
    sleep 0.1
  done

  start_all "$@"
  until [ "$waiting" -ge "$#" ]; do
    if grep -q '"released"' "$out"; then
      fail "race on cart $cart: only $waiting of $# commands were waiting when the lock was released"
    fi
    sleep 0.2
    waiting="$(lock_waiters "$cart")"
  done

  wait "$holder" || { cat "$out" >&2; fail "holding the lock of cart $cart failed"; }
  rm -f "$out"
  wait_all
}

# --- Setup and final checks

# Puts the saved setting rows back as they were, shop-specific rows included.
restore_settings() {
  [ -n "$(sql "SHOW TABLES LIKE '${BACKUP_TABLE}'")" ] || return 0
  sql "DELETE FROM ps_configuration WHERE name IN (${SAVED_SETTINGS});
       INSERT INTO ps_configuration SELECT * FROM ${BACKUP_TABLE};
       DROP TABLE ${BACKUP_TABLE}"
}

setup() {
  log "Order-flow test on $SVC"
  [ "$(sql "SELECT active FROM ps_module WHERE name = '${MODULE}'")" = "1" ] || fail "$MODULE must be installed and active"
  command -v jq >/dev/null || fail "jq is required"

  # A run killed before its exit trap leaves the backup: restore that first, so it isn't overwritten with test values.
  restore_settings
  sql "CREATE TABLE ${BACKUP_TABLE} AS SELECT * FROM ps_configuration WHERE name IN (${SAVED_SETTINGS})"
  trap restore_settings EXIT

  config_set PENSOPAY_PRIVATE_KEY "$PRIVATE_KEY"
  # Debug, so the log shows the OrderCreation result of each callback.
  config_set PENSOPAY_LOG_LEVEL debug
  config_delete PENSOPAY_API_KEY

  STATE_AUTHORIZED="$(config_get PENSOPAY_OS_AUTHORIZED)"
  STATE_REVIEW="$(config_get PENSOPAY_OS_REVIEW)"
  STATE_CAPTURED="$(config_get PS_OS_PAYMENT)"
  STATE_REFUNDED="$(config_get PS_OS_REFUND)"
  STATE_CANCELLED="$(config_get PS_OS_CANCELED)"
}

# The harness gives its payments IDs from 9000000000, and each of its carts has one product and one carrier, so any
# such cart with more than one order is a duplicate.
check_no_duplicate_orders() {
  local carts
  carts="$(sql "SELECT o.id_cart FROM ps_orders o
                WHERE o.id_cart IN (SELECT id_cart FROM ps_pensopay_transaction WHERE payment_id >= 9000000000)
                GROUP BY o.id_cart HAVING COUNT(*) > 1")"
  [ -z "$carts" ] || fail "carts with more than one order: $(tr '\n' ' ' <<<"$carts")"
  echo "OK: no test cart has more than one order."
}

# --- Scenarios

# Seeds a cart with a pending payment attempt. Sets CART, PID (payment ID) and REF (reference).
new_cart() {
  local seeded
  seeded="$(harness seed-cart)"
  CART="$(field "$seeded" .cart_id)"
  PID="$(field "$seeded" .payment_id)"
  REF="$(field "$seeded" .reference)"
}

# Adds another payment attempt to CART, as a second tab does. Sets ATTEMPT to its payment ID.
# Called directly, not in $(...): bash turns off set -e there, so a failed harness call would go unnoticed.
new_attempt() {
  local seeded
  seeded="$(harness seed-attempt "$CART")"
  ATTEMPT="$(field "$seeded" .payment_id)"
}

scenario_first_authorization() {
  new_cart
  send_callback authorized "$PID"
  expect "first authorization: orders" 1 "$(order_count "$CART")"
  expect "first authorization: state" "$STATE_AUTHORIZED" "$(order_state "$CART")"
  expect "first authorization: transaction" "$(order_id "$CART") $REF" \
    "$(sql "SELECT CONCAT(id_order, ' ', reference) FROM ps_pensopay_transaction WHERE payment_id = $PID")"
  expect "first authorization: order reference" "$REF" "$(sql "SELECT reference FROM ps_orders WHERE id_cart = $CART")"
  expect_log "first authorization" "$PID" '"result":"Created"'
  echo "OK: first authorization creates one order, with the payment's reference."
}

scenario_replay() {
  local body created
  new_cart
  body="$(harness callback-body authorized "$PID")"
  expect "replay: first delivery" 200 "$(post_callback "$body")"

  # pensopay redelivers the same body: the event log answers it without reaching order creation.
  expect "replay: same body" 200 "$(post_callback "$body")"
  expect "replay, same body: orders" 1 "$(order_count "$CART")"
  expect_log "replay, same body" "$PID" 'Ignored repeated pensopay callback'

  # A later delivery for the same payment has another body, so it reaches order creation.
  send_callback authorized "$PID" --updated-at=2026-12-01T10:05:00Z
  expect "replay, new body: orders" 1 "$(order_count "$CART")"
  expect_log "replay, new body" "$PID" '"result":"Exists"'
  created="$(harness create "$PID" authorized)"
  expect "replay: create" Exists "$(field "$created" .result)"
  echo "OK: a replayed authorization is ignored or ends in Exists, and creates no second order."
}

scenario_second_payment() {
  local second third result order
  new_cart
  send_callback authorized "$PID"
  order="$(order_id "$CART")"

  # No API key is set, so the second payment can't be cancelled and the merchant is told to do it.
  new_attempt
  second="$ATTEMPT"
  send_callback authorized "$second"
  expect "second payment: orders" 1 "$(order_count "$CART")"
  expect_log "second payment" "$second" '"result":"Duplicate"'
  expect "second payment: note" 1 "$(note_count "$order" "second payment ($second) was authorized for this cart and could not be cancelled")"

  new_attempt
  third="$ATTEMPT"
  result="$(harness create "$third" authorized --cancel=canceled)"
  expect "third payment: result" Duplicate "$(field "$result" .result)"
  expect "third payment: cancel request" "POST /v2/payments/$third/cancel" "$(field "$result" '.requests | join(",")')"
  expect "third payment: note" 1 "$(note_count "$order" "second payment ($third) was authorized for this cart and has been cancelled")"
  expect "third payment: state" canceled "$(tx_state "$third")"
  expect "third payment: orders" 1 "$(order_count "$CART")"
  echo "OK: another payment for the same cart is refused as Duplicate, cancelled, and noted on the order."
}

# The return page and the callback in parallel, a few rounds, as a lost race only shows now and then.
scenario_return_and_callback_race() {
  local round
  for round in 1 2 3 4 5; do
    new_cart
    race "$CART" "send_callback authorized $PID" "harness resolve-late $CART --get=authorized >/dev/null"
    expect "return and callback race, round $round: orders" 1 "$(order_count "$CART")"
    expect "return and callback race, round $round: transaction order" "$(order_id "$CART")" \
      "$(sql "SELECT id_order FROM ps_pensopay_transaction WHERE payment_id = $PID")"
  done
  echo "OK: the return page and the callback at the same time create one order (5 rounds)."
}

# A double click or a second tab ends in two payments for one cart, both authorized at the same time.
scenario_two_tabs() {
  local second order
  new_cart
  new_attempt
  second="$ATTEMPT"
  race "$CART" "send_callback authorized $PID" "send_callback authorized $second"
  order="$(order_id "$CART")"
  expect "two tabs: orders" 1 "$(order_count "$CART")"
  # Either payment may win; the other one gets the note.
  expect "two tabs: note for the losing payment" 1 "$(note_count "$order" "pensopay: a second payment (")"
  echo "OK: two payments for one cart authorized at the same time create one order, and the other one is noted."
}

scenario_callback_before_return() {
  local resolved
  new_cart
  send_callback authorized "$PID"
  # The return page sees the order and doesn't ask pensopay.
  resolved="$(harness resolve-late "$CART" --get=authorized)"
  expect "callback before return: requests" "" "$(field "$resolved" '.requests | join(",")')"
  expect "callback before return: orders" 1 "$(order_count "$CART")"
  echo "OK: callback before the return page: one order, and the return page doesn't ask pensopay."
}

scenario_return_before_callback() {
  local resolved
  new_cart
  resolved="$(harness resolve-late "$CART" --get=authorized)"
  expect "return before callback: requests" "GET /v2/payments/$PID" "$(field "$resolved" '.requests | join(",")')"
  expect "return before callback: order created" "$(order_id "$CART")" "$(field "$resolved" .order_id)"
  send_callback authorized "$PID"
  expect "return before callback: orders" 1 "$(order_count "$CART")"
  expect_log "return before callback" "$PID" '"result":"Exists"'
  echo "OK: return page before the callback: the return page creates the order, the callback finds it."
}

scenario_two_callbacks_race() {
  new_cart
  race "$CART" "send_callback authorized $PID" "send_callback captured $PID"
  expect "authorized and captured at once: orders" 1 "$(order_count "$CART")"
  expect "authorized and captured at once: state" "$STATE_CAPTURED" "$(order_state "$CART")"
  echo "OK: authorized and captured for one payment at the same time: one order, and it ends captured."
}

scenario_captured_before_authorized() {
  local order history
  new_cart
  send_callback captured "$PID"
  order="$(order_id "$CART")"
  expect "captured first: state" "$STATE_CAPTURED" "$(order_state "$CART")"
  history="$(history_count "$order")"

  send_callback authorized "$PID"
  expect "late authorized: orders" 1 "$(order_count "$CART")"
  expect "late authorized: state" "$STATE_CAPTURED" "$(order_state "$CART")"
  expect "late authorized: state history" "$history" "$(history_count "$order")"
  expect_log "late authorized" "$PID" '"result":"Exists"'
  echo "OK: captured before authorized creates the order captured, and the late authorized changes nothing."
}

# Sends payment.<state>, checks the order moved to the expected state without a note, then sends it again with
# another body, as a later delivery, and checks nothing changes. Args: label, state, expected order state.
expect_sync_once() {
  local label="$1" state="$2" expected="$3" order history
  order="$(order_id "$CART")"
  send_callback "$state" "$PID"
  expect "$label: state" "$expected" "$(order_state "$CART")"
  expect "$label: notes" 0 "$(note_count "$order" "pensopay:")"
  history="$(history_count "$order")"

  send_callback "$state" "$PID" --updated-at=2026-12-01T10:30:00Z
  expect "$label repeated: state" "$expected" "$(order_state "$CART")"
  expect "$label repeated: state history" "$history" "$(history_count "$order")"
  expect "$label repeated: notes" 0 "$(note_count "$order" "pensopay:")"
}

# The module has no back-office actions yet: the merchant captures, refunds or cancels in the pensopay app, and the
# callback, possibly delivered twice, brings the order along.
scenario_merchant_actions() {
  new_cart
  send_callback authorized "$PID"
  expect_sync_once "merchant capture" captured "$STATE_CAPTURED"
  expect_sync_once "merchant refund" refunded "$STATE_REFUNDED"

  new_cart
  send_callback authorized "$PID"
  expect_sync_once "merchant cancel" canceled "$STATE_CANCELLED"
  echo "OK: capture, refund and cancel in the pensopay app move the order once, and a repeated callback changes nothing."
}

scenario_cancel_then_retry() {
  local cancelled result retry
  new_cart
  cancelled="$PID"
  result="$(harness cancel "$CART" --get=pending --cancel=canceled)"
  expect "cancel: action" Cancelled "$(field "$result" .action)"
  expect "cancel: requests" "GET /v2/payments/$cancelled,POST /v2/payments/$cancelled/cancel" "$(field "$result" '.requests | join(",")')"
  expect "cancel: state" canceled "$(tx_state "$cancelled")"
  expect "cancel: orders" 0 "$(order_count "$CART")"

  new_attempt
  retry="$ATTEMPT"
  send_callback authorized "$retry"
  expect "retry: orders" 1 "$(order_count "$CART")"

  # The cancelled payment must never add a second order, even if it reports authorized late.
  send_callback authorized "$cancelled"
  expect "late authorized for the cancelled payment: orders" 1 "$(order_count "$CART")"
  expect_log "late authorized for the cancelled payment" "$cancelled" '"result":"Duplicate"'
  echo "OK: a cancelled payment and its retry create one order, from the retry."
}

scenario_cancel_after_authorization() {
  local result
  new_cart
  result="$(harness cancel "$CART" --get=authorized)"
  expect "cancel, already authorized: action" Confirmation "$(field "$result" .action)"
  expect "cancel, already authorized: requests" "GET /v2/payments/$PID" "$(field "$result" '.requests | join(",")')"
  expect "cancel, already authorized: orders" 0 "$(order_count "$CART")"

  # The cancel loses the race against the authorization: pensopay refuses it, and the payment is read again.
  new_cart
  result="$(harness cancel "$CART" --get=pending --cancel=error --refetch=authorized)"
  expect "cancel refused: action" Confirmation "$(field "$result" .action)"
  expect "cancel refused: requests" "GET /v2/payments/$PID,POST /v2/payments/$PID/cancel,GET /v2/payments/$PID" \
    "$(field "$result" '.requests | join(",")')"
  # The cancel page sends the customer on to the return page, which creates the order.
  harness resolve-late "$CART" --get=authorized >/dev/null
  expect "cancel refused, then return page: orders" 1 "$(order_count "$CART")"
  echo "OK: the cancel page leaves an authorized payment alone, also when its cancel loses the race."
}

main() {
  setup
  scenario_first_authorization
  scenario_replay
  scenario_second_payment
  scenario_return_and_callback_race
  scenario_two_tabs
  scenario_callback_before_return
  scenario_return_before_callback
  scenario_two_callbacks_race
  scenario_captured_before_authorized
  scenario_merchant_actions
  scenario_cancel_then_retry
  scenario_cancel_after_authorization
  # Reconciliation running while a late callback arrives is tested with reconciliation itself (ENG-3811).
  check_no_duplicate_orders
  log "Order-flow test passed for $SVC"
}

if [ "${BASH_SOURCE[0]}" = "$0" ]; then
  main
fi
