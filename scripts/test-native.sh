#!/usr/bin/env bash
# Runs the synchronous contract suite against the PHP handlers, the Go service
# and the Laravel Rust application.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="${PHP:-php}"
GO_PORT="${GO_PORT:-18080}"
RUST_PORT="${RUST_PORT:-18082}"

cleanup() { docker rm -f polyglot-go-identity polyglot-rust-identity >/dev/null 2>&1 || true; }
trap cleanup EXIT
cleanup

wait_for() {
  for _ in $(seq 1 300); do
    curl -sf -o /dev/null "$1" && return 0
    docker ps -q -f "name=$2" | grep -q . || { docker logs "$2"; return 1; }
    sleep 2
  done
  return 1
}

echo "==> starting Go identity service on :$GO_PORT"
MSYS_NO_PATHCONV=1 docker run -d --name polyglot-go-identity -p "$GO_PORT:8080" \
  -v "$ROOT:/repo" -v polyglot-gomod:/go/pkg/mod -w /repo/examples/go-identity golang:1.26 go run . >/dev/null

echo "==> starting Laravel Rust identity application on :$RUST_PORT"
MSYS_NO_PATHCONV=1 docker run -d --name polyglot-rust-identity -p "$RUST_PORT:8080" \
  -e APP_ENV=production -e APP_URL="http://127.0.0.1:$RUST_PORT" \
  -v "$ROOT:/repo" -v polyglot-cargo:/usr/local/cargo/registry -w /repo/examples/laravel-rust-identity rust:1 \
  sh -c 'cargo build --release -q && exec target/release/laravel-rust-identity serve --host 0.0.0.0 --port 8080' >/dev/null

wait_for "http://127.0.0.1:$GO_PORT/healthz" polyglot-go-identity
wait_for "http://127.0.0.1:$RUST_PORT/up" polyglot-rust-identity

echo "==> contract suite: php + go + rust"
cd "$ROOT"
POLYGLOT_GO_URL="http://127.0.0.1:$GO_PORT" POLYGLOT_RUST_URL="http://127.0.0.1:$RUST_PORT" \
  "$PHP" vendor/bin/pest tests/Contract/FindUserContractTest.php
