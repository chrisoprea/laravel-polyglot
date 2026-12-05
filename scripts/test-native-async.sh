#!/usr/bin/env bash
# Runs the asynchronous contract suite against the PHP queue and each native
# worker (WORKERS="go rust"). Redis, the worker and a server that records
# the reported completions run in containers.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="${PHP:-php}"
REDIS_PORT="${REDIS_PORT:-16379}"
TOKEN="test-$(date +%s)"
NET=polyglot-async
CAPTURE="$ROOT/.capture"
native() { command -v cygpath >/dev/null && cygpath -w "$1" || echo "$1"; }

cleanup() {
  if [ -n "${DEBUG:-}" ]; then docker logs polyglot-worker 2>&1 | tail -20 || true; fi
  docker rm -f polyglot-redis polyglot-capture polyglot-worker >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
  rm -rf "$CAPTURE"
}
trap cleanup EXIT
cleanup
mkdir -p "$CAPTURE"

docker network create "$NET" >/dev/null
docker run -d --name polyglot-redis --network "$NET" -p "$REDIS_PORT:6379" redis:8 >/dev/null

echo "==> starting completion capture server"
MSYS_NO_PATHCONV=1 docker run -d --name polyglot-capture --network "$NET" \
  -v "$(native "$ROOT/tests/Contract"):/srv:ro" -v "$(native "$CAPTURE"):/capture" \
  -e CAPTURE_DIR=/capture php:8.2-cli php -S 0.0.0.0:8080 /srv/capture-server.php >/dev/null

start_worker() {
  case "$1" in
    go) MSYS_NO_PATHCONV=1 docker run -d --name polyglot-worker --network "$NET" \
          -v "$(native "$ROOT"):/repo" -v polyglot-gomod:/go/pkg/mod -w /repo/examples/laravel-go-identity \
          "${WORKER_ENV[@]}" golang:1.27 \
          sh -c 'go build -buildvcs=false -o /tmp/app . && exec /tmp/app queue:work redis --queue=identity' >/dev/null ;;
    rust) MSYS_NO_PATHCONV=1 docker run -d --name polyglot-worker --network "$NET" \
          -v "$(native "$ROOT"):/repo" -v polyglot-cargo:/usr/local/cargo/registry -w /repo/examples/laravel-rust-identity \
          "${WORKER_ENV[@]}" rust:1 \
          sh -c 'cargo build --release -q && exec target/release/laravel-rust-identity queue:work redis --queue=identity' >/dev/null ;;
  esac

  for _ in $(seq 1 300); do
    docker logs polyglot-worker 2>&1 | grep -q 'Processing jobs' && return 0
    docker ps -q -f name=polyglot-worker | grep -q . || { docker logs polyglot-worker; return 1; }
    sleep 2
  done
  return 1
}

WORKER_ENV=(-e QUEUE_CONNECTION=redis -e REDIS_URL=redis://polyglot-redis:6379 -e REDIS_QUEUE=identity
  -e POLYGLOT_COMPLETIONS_URL=http://polyglot-capture:8080/polyglot/completions -e POLYGLOT_COMPLETIONS_TOKEN="$TOKEN")

for worker in ${WORKERS:-go rust}; do
  echo "==> Laravel ${worker^} worker (queue:work --queue=identity)"
  start_worker "$worker"

  echo "==> async contract suite: php + laravel-$worker"
  (cd "$ROOT" && \
    POLYGLOT_REDIS_HOST=127.0.0.1 POLYGLOT_REDIS_PORT="$REDIS_PORT" \
    POLYGLOT_CAPTURE_DIR="$(native "$CAPTURE")" POLYGLOT_COMPLETIONS_TOKEN="$TOKEN" \
    "$PHP" vendor/bin/pest tests/Contract/ExportAsyncContractTest.php)

  docker rm -f polyglot-worker >/dev/null
done
