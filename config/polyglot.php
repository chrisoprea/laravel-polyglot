<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Polyglot Enabled
    |--------------------------------------------------------------------------
    |
    | When disabled, every operation runs on its PHP handler, whatever the
    | routing below says. Business code does not change either way.
    |
    */

    'enabled' => env('POLYGLOT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Service Name
    |--------------------------------------------------------------------------
    |
    | This name is sent to native implementations as the calling service.
    |
    */

    'service_name' => env('POLYGLOT_SERVICE_NAME', env('APP_NAME', 'laravel')),

    /*
    |--------------------------------------------------------------------------
    | Contract Manifests
    |--------------------------------------------------------------------------
    |
    | The descriptor files generated from the contracts. Every operation and
    | its metadata is read from these files, never from PHP code.
    |
    */

    'manifests' => [
        base_path('gen/php/descriptor.json'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Handler Discovery
    |--------------------------------------------------------------------------
    |
    | Classes using #[Handles] or #[OnCompletion] are discovered in these
    | directories, in addition to the handlers listed explicitly. Run the
    | "polyglot:cache" command when deploying to skip discovery.
    |
    */

    'discover' => [
        app_path(),
    ],

    'handlers' => [],

    /*
    |--------------------------------------------------------------------------
    | Strict Mode
    |--------------------------------------------------------------------------
    |
    | In strict mode, messages passed to PHP handlers are serialized and
    | parsed again, so contract drift is caught before any native code.
    |
    */

    'strict' => env('POLYGLOT_STRICT', env('APP_ENV') === 'testing'),

    /*
    |--------------------------------------------------------------------------
    | Endpoints
    |--------------------------------------------------------------------------
    |
    | The native implementations. The "serves" option limits an endpoint to
    | the given domains, services or operations. The "queue" option is used
    | for asynchronous operations and requires an unprefixed Redis connection.
    |
    */

    'endpoints' => [

        // 'go' => [
        //     'driver' => 'connect',
        //     'url' => env('POLYGLOT_GO_URL', 'http://127.0.0.1:8080'),
        //     'token' => env('POLYGLOT_GO_TOKEN'),
        //     'serves' => ['identity'],
        //     'queue' => [
        //         'driver' => 'laravel-native',
        //         'connection' => 'polyglot',
        //         'queue' => 'identity',
        //         'tries' => 3,
        //     ],
        // ],

    ],

    /*
    |--------------------------------------------------------------------------
    | TLS
    |--------------------------------------------------------------------------
    |
    | Native endpoints served over https are verified against the system CA
    | bundle, or against the given CA file. A client certificate and key
    | authenticate the application to endpoints that require mutual TLS.
    |
    */

    'tls' => [
        'ca' => env('POLYGLOT_TLS_CA'),
        'cert' => env('POLYGLOT_TLS_CERT'),
        'key' => env('POLYGLOT_TLS_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Routing
    |--------------------------------------------------------------------------
    |
    | The most specific rule wins: operation, then service, then domain. A
    | rule names an implementation, or an array with a "fallback" that is
    | only used when the primary implementation certainly did not run.
    |
    | A "canary" sends a stable share of the traffic, by tenant or by
    | correlation id, to another implementation; changing the "salt"
    | reshuffles it. A "shadow" calls another implementation in the
    | background and compares its output, for shadow safe operations only.
    |
    */

    'routing' => [

        'default' => 'php',

        'domains' => [],

        'services' => [],

        'operations' => [

            // 'identity.user.find' => [
            //     'use' => 'php',
            //     'canary' => ['use' => 'go', 'percentage' => 5, 'by' => 'tenant', 'salt' => '2026-12'],
            //     'shadow' => ['use' => 'rust', 'percentage' => 10],
            // ],

        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Asynchronous Operations
    |--------------------------------------------------------------------------
    |
    | Asynchronous operations routed to PHP are queued on this connection
    | and queue. Null uses the application's default queue.
    |
    */

    'async' => [
        'connection' => env('POLYGLOT_QUEUE_CONNECTION'),
        'queue' => env('POLYGLOT_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Shadow Comparisons
    |--------------------------------------------------------------------------
    |
    | Shadow calls are compared on this queue connection and queue, after
    | the primary response has been returned. Null uses the default queue.
    |
    */

    'shadow' => [
        'connection' => env('POLYGLOT_SHADOW_CONNECTION'),
        'queue' => env('POLYGLOT_SHADOW_QUEUE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit Breaker
    |--------------------------------------------------------------------------
    |
    | After "failures" consecutive failures of a native implementation, each
    | within "decay" seconds of the last, its circuit opens: calls fail fast
    | as unavailable, and fall back when the route allows it, for "cooldown"
    | seconds. An endpoint may override these options under its "circuit"
    | key, or set it to false. The state is shared through the cache store.
    |
    */

    'circuit' => [
        'enabled' => env('POLYGLOT_CIRCUIT', true),
        'store' => env('POLYGLOT_CIRCUIT_STORE'),
        'failures' => 5,
        'decay' => 60,
        'cooldown' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Telemetry
    |--------------------------------------------------------------------------
    |
    | Every execution fires an OperationExecuted event and every shadow
    | comparison a ShadowCompared event. With OpenTelemetry enabled, each
    | execution is also traced, and durations and shadow mismatches are
    | recorded as metrics. This requires the "open-telemetry/api" package.
    |
    */

    'telemetry' => [
        'events' => env('POLYGLOT_EVENTS', true),
        'opentelemetry' => env('POLYGLOT_OPENTELEMETRY', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Completions
    |--------------------------------------------------------------------------
    |
    | Native workers report the outcome of asynchronous operations to this
    | route using the bearer token. Each outcome reaches the #[OnCompletion]
    | listeners once. Set the path to null to disable the route.
    |
    */

    'completions' => [

        'path' => '/polyglot/completions',

        'token' => env('POLYGLOT_COMPLETIONS_TOKEN'),

        'middleware' => [],

        'inbox' => [
            'store' => env('POLYGLOT_INBOX_STORE'),
            'ttl' => 86400,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Execution Context
    |--------------------------------------------------------------------------
    |
    | An invokable class that receives the execution context and the current
    | request, and returns the context with the tenant and the actor token.
    |
    */

    'context' => null,

];
