#!/usr/bin/env bash
# Calls identity.user.find from Go on the Go service and on the Laravel Rust
# application directly, through the generated client only, and checks that
# both answer the same.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
NET=polyglot-direct
native() { command -v cygpath >/dev/null && cygpath -w "$1" || echo "$1"; }

cleanup() {
  docker rm -f polyglot-direct-go polyglot-direct-rust >/dev/null 2>&1 || true
  docker network rm "$NET" >/dev/null 2>&1 || true
}
trap cleanup EXIT
cleanup

docker network create "$NET" >/dev/null

echo "==> starting Go identity service"
MSYS_NO_PATHCONV=1 docker run -d --name polyglot-direct-go --network "$NET" \
  -v "$(native "$ROOT"):/repo" -v polyglot-gomod:/go/pkg/mod -w /repo/examples/go-identity golang:1.26 go run . >/dev/null

echo "==> starting Laravel Rust identity application"
MSYS_NO_PATHCONV=1 docker run -d --name polyglot-direct-rust --network "$NET" \
  -e APP_ENV=production -e APP_URL=http://polyglot-direct-rust:8080 \
  -v "$(native "$ROOT"):/repo" -v polyglot-cargo:/usr/local/cargo/registry -w /repo/examples/laravel-rust-identity rust:1 \
  sh -c 'cargo build --release -q && exec target/release/laravel-rust-identity serve --host 0.0.0.0 --port 8080' >/dev/null

call() {
  MSYS_NO_PATHCONV=1 docker run --rm --network "$NET" \
    -v "$(native "$ROOT"):/repo" -v polyglot-gomod:/go/pkg/mod -w /repo/examples/go-client golang:1.26 \
    sh -c "until wget -q -O /dev/null $2; do sleep 2; done; go run . $1 u-1 u-2 missing ''"
}

expected='{"user_id":"u-1","email":"ana@example.test","name":"Ana Pop"}
{"user_id":"u-2","email":"ion@example.test","name":"Ion Rusu"}
{"user_id":"missing","code":"not_found","reason":"user.not_found"}
{"user_id":"","code":"invalid_argument","reason":"request.invalid"}'

status=0

for target in go rust; do
  case "$target" in
    go) actual="$(call http://polyglot-direct-go:8080 http://polyglot-direct-go:8080/healthz)" ;;
    rust) actual="$(call http://polyglot-direct-rust:8080 http://polyglot-direct-rust:8080/up)" ;;
  esac

  if [ "$actual" = "$expected" ]; then
    echo "==> go -> $target: OK"
  else
    echo "==> go -> $target: MISMATCH"
    diff <(echo "$expected") <(echo "$actual") || true
    status=1
  fi
done

exit "$status"
