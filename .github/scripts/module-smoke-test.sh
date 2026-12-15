#!/usr/bin/env bash
#
# Smoke test: start a PrestaShop shop from docker-compose.yml, install the
# module through the PrestaShop console, uninstall it, and check both steps.
#
#   .github/scripts/module-smoke-test.sh ps81    (or: make smoke V=81)
#
# Override the image with PS81_TAG, PS82_TAG, PS90_TAG or PS92_TAG to test
# another PHP version. The shop is left running; stop it with `make down`.
#
# After install, every hook in EXPECTED_HOOKS must be registered. After
# uninstall, no hook registrations may remain.
#
# After the first install, the callback endpoint must answer 401, 405 and 200
# with no body and no cookie, also in maintenance mode.
#
# Set LEGACY_PHP_TAG to an image of the same PrestaShop version on PHP below
# 8.1 to also test the PHP version guard. The script then installs the module,
# switches the same shop to that image (no reinstall of PrestaShop), and checks
# that the module loads with a warning, can be uninstalled, and refuses to
# install again. Afterwards it switches the shop back.
#
#   LEGACY_PHP_TAG=8.1.7-7.4-apache make smoke V=81
#
# The console command is not trusted on its own: on PrestaShop 8.1,
# `prestashop:module install` exits 0 even when the install fails. Each step
# is therefore also checked in the database.

set -euo pipefail

SVC="${1:-}"
case "$SVC" in
  ps81 | ps82 | ps90 | ps92) ;;
  *)
    echo "Usage: $0 ps81|ps82|ps90|ps92" >&2
    exit 2
    ;;
esac

V="${SVC#ps}"
DB="db${V}"
PORT="80${V}"
TAG_VAR="PS${V}_TAG"
MODULE="pensopay"
WAIT_SECONDS="${WAIT_SECONDS:-600}"
LEGACY_PHP_TAG="${LEGACY_PHP_TAG:-}"

# Keep in sync with Pensopay::HOOKS in pensopay.php. Sorted, to compare with the query output.
EXPECTED_HOOKS="actionEmailSendBefore
actionFrontControllerInitAfter
actionFrontControllerSetMedia
actionOrderStatusPostUpdate
displayPaymentReturn
paymentOptions"

# Keep in sync with Installer (creates) and Pensopay::TABLES (drops).
TABLES="ps_pensopay_transaction ps_pensopay_callback_event ps_pensopay_held_email"

# Keep in sync with OrderStates::DEFINITIONS. Each entry is key:paid:logable:invoice.
ORDER_STATES="PENSOPAY_OS_PENDING:0:0:0 PENSOPAY_OS_AUTHORIZED:1:1:0 PENSOPAY_OS_REVIEW:0:0:0"

cd "$(dirname "$0")/../.."

COMPOSE=(docker compose --profile "$SVC")

log() { printf '\n==> %s\n' "$*"; }

fail() {
  echo "FAIL: $*" >&2
  log "Shop container logs (last 200 lines)"
  "${COMPOSE[@]}" logs --no-color --tail 200 "$SVC" || true
  log "PrestaShop logs (var/logs)"
  "${COMPOSE[@]}" exec -T "$SVC" sh -c 'tail -n 100 var/logs/*.log 2>/dev/null || echo "(no log files)"' || true
  exit 1
}

# As the web server's user: files that PHP creates as root (var/cache) would break the shop afterwards.
shop_exec() { "${COMPOSE[@]}" exec -T -u www-data "$SVC" "$@"; }
sql() { "${COMPOSE[@]}" exec -T -e MYSQL_PWD=prestashop "$DB" mariadb -uroot prestashop -Nse "$1"; }

# Prints the module's `active` value, or nothing if the module is not installed.
module_state() { sql "SELECT active FROM ps_module WHERE name = '${MODULE}'"; }
module_id() { sql "SELECT id_module FROM ps_module WHERE name = '${MODULE}'"; }

# Prints the names of the hooks the module is registered on, sorted, one per line.
module_hooks() {
  sql "SELECT DISTINCT h.name FROM ps_hook_module hm
       JOIN ps_hook h ON h.id_hook = hm.id_hook
       JOIN ps_module m ON m.id_module = hm.id_module
       WHERE m.name = '${MODULE}' ORDER BY h.name"
}

# Starts the shop, with the image tag in $1 if given, and waits until it answers.
start_shop() {
  if [ -n "${1:-}" ]; then
    export "$TAG_VAR=$1"
  fi
  log "Starting $SVC ($("${COMPOSE[@]}" config --images | grep '^prestashop/'))"
  "${COMPOSE[@]}" up -d

  local code deadline=$((SECONDS + WAIT_SECONDS))
  until code="$(curl -s -o /dev/null -w '%{http_code}' -H "Host: localhost:$PORT" "http://127.0.0.1:$PORT/")" \
    && [[ "$code" =~ ^(200|301|302)$ ]]; do
    if [ -z "$("${COMPOSE[@]}" ps --status running -q "$SVC")" ]; then
      fail "$SVC stopped before the shop was ready"
    fi
    if [ "$SECONDS" -ge "$deadline" ]; then
      fail "shop not ready after ${WAIT_SECONDS}s (last HTTP status: ${code:-none})"
    fi
    sleep 5
  done
  PHP_VERSION="$(shop_exec php -r 'echo PHP_VERSION;')"
  echo "Shop is up (HTTP $code) on PHP $PHP_VERSION."
}

# Runs a console module action. Prints its output and sets ACTION_OUTPUT.
# Fails if the command exits non-zero, unless $2 is "allow-failure".
module_action() {
  local status=0
  ACTION_OUTPUT="$(shop_exec php bin/console prestashop:module "$1" "$MODULE" 2>&1)" || status=$?
  echo "$ACTION_OUTPUT"
  if [ "$status" -ne 0 ] && [ "${2:-}" != "allow-failure" ]; then
    fail "'prestashop:module $1 $MODULE' exited with $status"
  fi
}

# The second insert of each pair must hit a unique key. The test rows are removed afterwards.
check_unique_keys() {
  local tx="INSERT INTO ps_pensopay_transaction (id_order, id_cart, id_shop, payment_id, reference, date_add, date_upd) VALUES"
  sql "$tx (0, 0, 1, 999000001, 'SMOKE-1', NOW(), NOW())"
  if sql "$tx (0, 0, 1, 999000001, 'SMOKE-2', NOW(), NOW())" 2>/dev/null; then
    fail "ps_pensopay_transaction accepted a duplicate payment_id"
  fi
  sql "DELETE FROM ps_pensopay_transaction WHERE reference LIKE 'SMOKE-%'"
  echo "OK: ps_pensopay_transaction rejects a duplicate payment ID."

  local event="INSERT INTO ps_pensopay_callback_event (payment_id, event, event_key, result, date_received) VALUES"
  sql "$event (999000001, 'smoke', 'SMOKE-EVENT', 'ok', NOW())"
  if sql "$event (999000001, 'smoke', 'SMOKE-EVENT', 'ok', NOW())" 2>/dev/null; then
    fail "ps_pensopay_callback_event accepted a duplicate event_key"
  fi
  sql "DELETE FROM ps_pensopay_callback_event WHERE event_key = 'SMOKE-EVENT'"
  echo "OK: ps_pensopay_callback_event rejects a duplicate event key."
}

install_and_check() {
  log "Installing $MODULE on PHP $PHP_VERSION"
  module_action install
  if grep -qi 'cannot' <<<"$ACTION_OUTPUT"; then fail "install reported an error"; fi
  local state hooks
  state="$(module_state)"
  [ "$state" = "1" ] || fail "after install, expected ps_module.active = 1, got '${state}'"
  echo "OK: $MODULE is installed and active."

  hooks="$(module_hooks)"
  if [ "$hooks" != "$EXPECTED_HOOKS" ]; then
    echo "Expected hooks:"; echo "$EXPECTED_HOOKS"
    echo "Registered hooks:"; echo "${hooks:-(none)}"
    fail "registered hooks do not match the expected hooks"
  fi
  echo "OK: $MODULE is registered on all expected hooks."

  local env
  env="$(sql "SELECT value FROM ps_configuration WHERE name = 'PENSOPAY_ENVIRONMENT'")"
  [ "$env" = "test" ] || fail "after install, expected PENSOPAY_ENVIRONMENT = test, got '${env}'"
  echo "OK: $MODULE starts in the test environment."

  local log_level
  log_level="$(sql "SELECT value FROM ps_configuration WHERE name = 'PENSOPAY_LOG_LEVEL'")"
  [ "$log_level" = "error" ] || fail "after install, expected PENSOPAY_LOG_LEVEL = error, got '${log_level}'"
  echo "OK: $MODULE starts with error-only logging."

  local table
  for table in $TABLES; do
    [ -n "$(sql "SHOW TABLES LIKE '${table}'")" ] || fail "after install, expected table ${table}"
  done
  echo "OK: $MODULE created its tables."
  check_unique_keys

  local entry key flags os_id actual
  STATE_IDS=""
  for entry in $ORDER_STATES; do
    key="${entry%%:*}"
    flags="${entry#*:}"
    os_id="$(sql "SELECT value FROM ps_configuration WHERE name = '${key}'")"
    actual="$(sql "SELECT CONCAT(paid, ':', logable, ':', invoice) FROM ps_order_state
                   WHERE id_order_state = '${os_id}' AND module_name = '${MODULE}' AND deleted = 0")"
    [ "$actual" = "$flags" ] || fail "after install, expected ${key} to point to an active $MODULE order state with paid:logable:invoice = ${flags}, got '${actual}' (id '${os_id}')"
    echo "OK: $MODULE created order state ${key} ($os_id)."
    STATE_IDS="$STATE_IDS $os_id"
  done
}

# POSTs (or GETs with method GET) to the callback endpoint and checks the status. Every answer must have
# an empty body (no theme) and set no cookie. Args: label, expected status, method, body, signature.
callback_request() {
  local label="$1" expected="$2" method="$3" body="$4" signature="$5" headers code
  headers="$(mktemp)"
  local args=(-s -o /dev/null -D "$headers" -w '%{http_code}' -X "$method" -H "Host: localhost:$PORT"
    "http://127.0.0.1:$PORT/index.php?fc=module&module=${MODULE}&controller=callback")
  if [ "$method" = "POST" ]; then args+=(-H 'Content-Type: application/json' --data-binary "$body"); fi
  if [ -n "$signature" ]; then args+=(-H "Pensopay-Signature: $signature"); fi
  code="$(curl "${args[@]}")"
  [ "$code" = "$expected" ] || { cat "$headers"; fail "callback, $label: expected HTTP $expected, got $code"; }
  ! grep -qi '^set-cookie:' "$headers" || { cat "$headers"; fail "callback, $label: response sets a cookie"; }
  ! grep -qi '^content-length: [1-9]' "$headers" || fail "callback, $label: response has a body"
  rm -f "$headers"
  echo "OK: callback, $label: HTTP $code, no body, no cookie."
}

check_callback_endpoint() {
  local key="smoke-test-private-key"
  local body='{"type":"payment","event":"payment.authorized","resource_id":999000001,"resource":{}}'
  local signature shop_enable
  signature="$(printf '%s' "$body" | openssl dgst -sha256 -hmac "$key" | sed 's/^.*= //')"
  # Uninstall deletes this key again, like the rest of the module's configuration.
  sql "INSERT INTO ps_configuration (name, value, date_add, date_upd) VALUES ('PENSOPAY_PRIVATE_KEY', '${key}', NOW(), NOW())"

  callback_request "no signature" 401 POST "$body" ""
  callback_request "wrong signature" 401 POST "$body" "$(printf '0%.0s' {1..64})"
  callback_request "GET" 405 GET "" ""
  callback_request "signed payment.authorized" 200 POST "$body" "$signature"

  shop_enable="$(sql "SELECT value FROM ps_configuration WHERE name = 'PS_SHOP_ENABLE' LIMIT 1")"
  sql "UPDATE ps_configuration SET value = '0' WHERE name = 'PS_SHOP_ENABLE'"
  local status=0
  ( callback_request "maintenance mode" 401 POST "$body" "" ) || status=$?
  sql "UPDATE ps_configuration SET value = '${shop_enable}' WHERE name = 'PS_SHOP_ENABLE'"
  [ "$status" -eq 0 ] || exit 1
}

uninstall_and_check() {
  local id state rows
  id="$(module_id)"
  log "Uninstalling $MODULE on PHP $PHP_VERSION"
  module_action uninstall
  if grep -qi 'cannot' <<<"$ACTION_OUTPUT"; then fail "uninstall reported an error"; fi
  state="$(module_state)"
  [ -z "$state" ] || fail "after uninstall, expected no ps_module row, got active = '${state}'"
  rows="$(sql "SELECT COUNT(*) FROM ps_hook_module WHERE id_module = ${id}")"
  [ "$rows" = "0" ] || fail "after uninstall, expected no ps_hook_module rows for id_module $id, got $rows"
  # The order state IDs are kept, so a reinstall reuses the states.
  rows="$(sql "SELECT COUNT(*) FROM ps_configuration WHERE name LIKE 'PENSOPAY\\_%' AND name NOT LIKE 'PENSOPAY\\_OS\\_%'")"
  [ "$rows" = "0" ] || fail "after uninstall, expected no PENSOPAY_ configuration rows except order state IDs, got $rows"
  local table
  for table in $TABLES; do
    [ -z "$(sql "SHOW TABLES LIKE '${table}'")" ] || fail "after uninstall, expected table ${table} to be dropped"
  done
  # The state is kept for existing orders, but hidden from the back office.
  rows="$(sql "SELECT COUNT(*) FROM ps_order_state WHERE module_name = '${MODULE}' AND deleted = 0")"
  [ "$rows" = "0" ] || fail "after uninstall, expected the $MODULE order state to be marked deleted, got $rows active"
  echo "OK: $MODULE is uninstalled and no hook registrations, configuration or tables remain."
}

# Bootstraps PrestaShop and creates the module instance, as the back-office
# module page does. Fails on a fatal error, including a parse error.
# Prints the module's warning, which the module list shows.
check_module_loads() {
  local output status=0
  log "Loading $MODULE like the module page does, on PHP $PHP_VERSION"
  output="$(shop_exec php -r '
    define("_PS_ADMIN_DIR_", getcwd() . "/admin-dev");
    require "config/config.inc.php";
    $module = Module::getInstanceByName("'"$MODULE"'");
    echo is_object($module) ? "Loaded module: " . get_class($module) . PHP_EOL . "Warning: " . $module->warning . PHP_EOL : "Module not found" . PHP_EOL;
  ' 2>&1)" || status=$?
  echo "$output"
  if [ "$status" -ne 0 ] || grep -qi 'fatal error\|parse error' <<<"$output"; then
    fail "loading $MODULE exited with $status or reported a fatal error"
  fi
  grep -q 'Loaded module: Pensopay' <<<"$output" || fail "$MODULE could not be loaded"
  MODULE_WARNING="$(sed -n 's/^Warning: //p' <<<"$output")"
}

if [ ! -f vendor/autoload.php ]; then
  echo "vendor/autoload.php is missing. Run 'composer install' first." >&2
  exit 1
fi

start_shop
if [ -n "$(module_state)" ]; then
  fail "$MODULE is already installed in $SVC. Uninstall it, or run 'make reset V=$V' for a clean shop."
fi

install_and_check
first_state_ids="$STATE_IDS"
check_callback_endpoint
uninstall_and_check

# A reinstall must reuse the order states instead of creating new ones.
install_and_check
[ "$STATE_IDS" = "$first_state_ids" ] || fail "reinstall created new order states: IDs were${first_state_ids}, now${STATE_IDS}"
echo "OK: reinstall reused the order states."
uninstall_and_check

if [ -n "$LEGACY_PHP_TAG" ]; then
  # Installed on a supported PHP, then the server is downgraded.
  install_and_check
  original_tag="${!TAG_VAR:-}"
  start_shop "$LEGACY_PHP_TAG"

  check_module_loads
  grep -q 'requires PHP 8.1' <<<"$MODULE_WARNING" \
    || fail "expected the module list warning to contain 'requires PHP 8.1', got '${MODULE_WARNING}'"
  echo "OK: the module list shows the PHP version warning."

  uninstall_and_check

  log "Installing $MODULE on PHP $PHP_VERSION (expected to be refused)"
  module_action install allow-failure
  state="$(module_state)"
  [ -z "$state" ] || fail "install should have been refused, but ps_module has a row with active = '${state}'"
  grep -q 'requires PHP 8.1' <<<"$ACTION_OUTPUT" || fail "install output does not contain 'requires PHP 8.1'"
  echo "OK: install was refused with the PHP version message, and nothing was written to ps_module."

  # Leave the shop on the image it started with.
  if [ -n "$original_tag" ]; then
    start_shop "$original_tag"
  else
    unset "$TAG_VAR"
    start_shop
  fi
fi

log "Smoke test passed for $SVC"
