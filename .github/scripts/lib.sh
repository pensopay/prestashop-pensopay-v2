#!/usr/bin/env bash
#
# Shared helpers for the shop test scripts in this folder. Source it after
# setting SVC to ps81, ps82, ps90 or ps92:
#
#   SVC="${1:-}"
#   source "$(dirname "$0")/lib.sh"
#
# Changes to the repository root and sets V, DB, PORT, TAG_VAR, MODULE and COMPOSE.

case "${SVC:-}" in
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

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

COMPOSE=(docker compose --profile "$SVC")

log() { printf '\n==> %s\n' "$*"; }

# All to stderr, so a failure inside $(...) still shows its logs.
fail() {
  {
    echo "FAIL: $*"
    log "Shop container logs (last 200 lines)"
    "${COMPOSE[@]}" logs --no-color --tail 200 "$SVC" || true
    log "PrestaShop logs (var/logs)"
    "${COMPOSE[@]}" exec -T "$SVC" sh -c 'tail -n 100 var/logs/*.log 2>/dev/null || echo "(no log files)"' || true
  } >&2
  exit 1
}

# As the web server's user: files that PHP creates as root (var/cache) would break the shop afterwards.
shop_exec() { "${COMPOSE[@]}" exec -T -u www-data "$SVC" "$@"; }
sql() { "${COMPOSE[@]}" exec -T -e MYSQL_PWD=prestashop "$DB" mariadb -uroot prestashop -Nse "$1"; }
