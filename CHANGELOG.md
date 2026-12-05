# Changelog

All notable changes are documented in this file. This project follows [Semantic Versioning](https://semver.org).

## v0.1.0

First release.

- Operations declared in protobuf contracts, with PHP implementations marked by `#[Handles]` and errors mapped by `#[MapError]`
- Synchronous calls to native implementations over Connect, routed by operation, service or domain
- Fallbacks to PHP when a native call certainly did not run, and a circuit breaker per native implementation
- Sticky canaries by tenant or correlation id, and shadow comparison under the contract's rules
- Asynchronous operations on the Laravel queue or on Laravel Go and Laravel Rust queues, with `#[OnCompletion]` listeners
- Events and OpenTelemetry traces and metrics
- `polyglot:list`, `polyglot:doctor`, `polyglot:inventory`, `polyglot:cache` and `polyglot:clear`
- The readiness report, a Go command that tells which operations no longer need PHP and which native code no longer needs the bridge
