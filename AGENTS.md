# Laravel Polyglot

Guidance for coding agents working on this package. Users of the package get their own guidance through Laravel Boost, from `resources/boost`.

## What this is

A Laravel package (`chrisoprea/laravel-polyglot`) that moves a Laravel application to Laravel Go and Laravel Rust one operation at a time. Operations are declared in protobuf contracts; the bridge routes each call to PHP or to a native implementation over Connect (HTTP + JSON), with canaries, shadows, fallbacks and a circuit breaker. Asynchronous operations go through Laravel Go and Laravel Rust Redis queues and come back over HTTP. The package is designed to be removed once the migration is done.

## Layout

| Path | Contents |
|---|---|
| `src/Core` | The framework-free core: registry, routing, drivers, shadow comparison, telemetry, errors. Must not depend on Laravel. |
| `src/Laravel` | The Laravel integration: service provider, facade, queue drivers, completions controller, commands, events. |
| `src/Attributes` | `#[Handles]`, `#[MapError]`, `#[Operation]`, `#[OnCompletion]`. |
| `proto/polyglot` | The bridge's own protocol (options, envelope, errors), shipped to users. |
| `generated/` | PHP generated from `proto/`. Never edit by hand. |
| `config/polyglot.php` | The published configuration. |
| `resources/boost` | Laravel Boost guideline and skill shipped to users. |
| `examples/` | The same operations in Laravel Go, Laravel Rust and plain Go, with their contracts and generated code. |
| `tools/readiness` | The Go readiness report. |
| `tests/` | Pest tests: `Core`, `Laravel`, `Contract` (run against every implementation) and `Architecture`. |
| `docs/` | Operations, compatibility with Laravel Go and Laravel Rust, design decisions. |

## Commands

```bash
composer test                   # Pest
scripts/contracts.sh            # lint protos and regenerate generated/ and examples/gen (needs buf)
scripts/test-native.sh          # contract suites against Go and Laravel Rust (Docker)
scripts/test-native-async.sh    # async suites against Laravel Go and Laravel Rust workers (Docker)
scripts/test-native-direct.sh   # Go calling the native implementations directly (Docker)
```

The Go modules (`examples/*`, `tools/readiness`) must pass `gofmt -l`, `go vet ./...` and `go test ./...`.

## Rules

- Keep `Polyglot\Bridge\Core` free of `Illuminate\*`. `tests/Architecture/CoreBoundaryTest.php` enforces it.
- Every change comes with tests. The suite must pass on PHP 8.2 to 8.5 with Laravel 12 and 13, at lowest and highest dependencies.
- After changing anything in `proto/` or `examples/contracts/`, run `scripts/contracts.sh` and commit the regenerated code. Never edit `generated/` or `examples/gen/` by hand. Breaking checks use `WIRE_JSON`.
- Native examples depend only on generated code and their framework, never on the bridge (decision 10 in `docs/decisions.md`).
- A fallback may only run when the native call certainly did not run. Never fall back after a timeout or an unknown transport failure.
- Never log or trace values of requests, responses or the actor token. Shadow mismatches report field paths only.
- Before changing a behaviour described in `docs/decisions.md`, update the decision and say why.
- Keep `README.md`, `docs/` and `resources/boost` in step with any change to the public API, the configuration or the native integration.

## Code style

- Follow the Laravel framework's own style: `declare(strict_types=1)`, constructor promotion, short docblocks that say what a method does (no comments that restate the code), descriptive names.
- Public API: the facade, `Bridge`, `OperationCall`, `ExecutionContext`, the attributes, `ErrorCode`, `PolyglotException`, the events, the commands and the config keys. Changing any of them is a breaking change.

## Commits and releases

Releases are cut by semantic-release from Conventional Commits: `type(scope): subject`. `fix` releases a patch, `feat` a minor, `!` or `BREAKING CHANGE:` a major. `docs`, `test`, `ci`, `refactor` and `chore` release nothing. Do not edit `CHANGELOG.md` by hand.
