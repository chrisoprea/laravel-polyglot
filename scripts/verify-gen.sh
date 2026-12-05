#!/usr/bin/env bash
# Verifies that the generated code builds on its own, without the bridge.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
GO_IMAGE="${GO_IMAGE:-golang:1.26}"
RUST_IMAGE="${RUST_IMAGE:-rust:1-slim}"

echo "==> go: vet"
MSYS_NO_PATHCONV=1 docker run --rm -v "$ROOT/examples/gen/go:/src:ro" -v polyglot-gomod:/go/pkg/mod "$GO_IMAGE" \
  sh -c 'cp -r /src /build && cd /build && go mod tidy && go vet ./...'

echo "==> rust: cargo check"
MSYS_NO_PATHCONV=1 docker run --rm -v "$ROOT/examples/gen/rust:/src" -w /src -e CARGO_TARGET_DIR=/tmp/target "$RUST_IMAGE" \
  cargo check --quiet

echo "==> php: lint generated classes"
MSYS_NO_PATHCONV=1 docker run --rm -v "$ROOT:/src:ro" -w /src php:8.2-cli \
  sh -c 'find generated examples/gen/php -name "*.php" -print0 | xargs -0 -n1 php -l >/dev/null'

echo "==> generated code OK"
