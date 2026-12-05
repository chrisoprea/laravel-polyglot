<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel;

use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Redis\Factory as Redis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use OpenTelemetry\API\Globals;
use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Driver\ConnectDriver;
use Polyglot\Bridge\Core\Driver\Http\GuzzleTransport;
use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Driver\LocalDriver;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Bridge\Core\Registry\RegistryBuilder;
use Polyglot\Bridge\Core\Resilience\CircuitBreaker;
use Polyglot\Bridge\Core\Routing\Resolver;
use Polyglot\Bridge\Core\Telemetry\OpenTelemetry;
use Polyglot\Bridge\Core\Telemetry\Telemetry;
use Polyglot\Bridge\Core\Telemetry\TelemetryStack;
use Polyglot\Bridge\Laravel\Async\CompletionController;
use Polyglot\Bridge\Laravel\Async\Completions;
use Polyglot\Bridge\Laravel\Async\LocalQueueDriver;
use Polyglot\Bridge\Laravel\Async\NativeQueueDriver;
use Polyglot\Bridge\Laravel\Console\CacheCommand;
use Polyglot\Bridge\Laravel\Console\ClearCommand;
use Polyglot\Bridge\Laravel\Console\DoctorCommand;
use Polyglot\Bridge\Laravel\Console\InventoryCommand;
use Polyglot\Bridge\Laravel\Console\ListCommand;
use Polyglot\Bridge\Laravel\Shadow\QueuedShadows;
use Polyglot\Bridge\Laravel\Telemetry\EventTelemetry;

class PolyglotServiceProvider extends ServiceProvider
{
    /**
     * Register any package services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/polyglot.php', 'polyglot');

        $this->registerRegistry();
        $this->registerDrivers();
        $this->registerTelemetry();
        $this->registerBridge();
        $this->registerExecutionContext();
    }

    /**
     * Bootstrap any package services.
     */
    public function boot(): void
    {
        $this->registerCompletionRoute();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../../config/polyglot.php' => $this->app->configPath('polyglot.php'),
        ], 'polyglot-config');

        $this->commands([
            CacheCommand::class,
            ClearCommand::class,
            DoctorCommand::class,
            InventoryCommand::class,
            ListCommand::class,
        ]);

        if (method_exists($this, 'optimizes')) {
            $this->optimizes(optimize: 'polyglot:cache', clear: 'polyglot:clear', key: 'polyglot');
        }
    }

    /**
     * Register the operation registry and the resolver.
     */
    protected function registerRegistry(): void
    {
        $this->app->singleton(Registry::class, function (Application $app) {
            return is_file($cache = static::cachePath($app))
                ? Registry::fromArray(require $cache)
                : static::buildRegistry($app);
        });

        $this->app->singleton(Resolver::class, fn (Application $app) => new Resolver(
            $app->make(Registry::class),
            $app['config']['polyglot.routing'],
            $app['config']['polyglot.endpoints'],
            (bool) $app['config']['polyglot.enabled'],
        ));
    }

    /**
     * Register the services the drivers depend on.
     */
    protected function registerDrivers(): void
    {
        $this->app->singletonIf(HttpTransport::class, fn (Application $app) => new GuzzleTransport(new Client(array_filter([
            RequestOptions::VERIFY => $app['config']['polyglot.tls.ca'] ?: true,
            RequestOptions::CERT => $app['config']['polyglot.tls.cert'],
            RequestOptions::SSL_KEY => $app['config']['polyglot.tls.key'],
        ], fn ($value) => $value !== null && $value !== ''))));

        $this->app->singleton(LocalDriver::class, fn (Application $app) => new LocalDriver(
            $app->make(Registry::class),
            $app->make(...),
            (bool) $app['config']['polyglot.strict'],
        ));

        $this->app->singleton(Completions::class, fn (Application $app) => new Completions(
            $app->make(Registry::class),
            $app,
            $app->make('cache')->store($app['config']['polyglot.completions.inbox.store']),
            (int) $app['config']['polyglot.completions.inbox.ttl'],
        ));
    }

    /**
     * Register the bridge.
     */
    protected function registerBridge(): void
    {
        $this->app->singleton(Bridge::class, fn (Application $app) => new Bridge(
            $app->make(Registry::class),
            $app->make(Resolver::class),
            [
                'local' => $app->make(LocalDriver::class),
                'connect' => new ConnectDriver($app->make(HttpTransport::class)),
                'local-queue' => new LocalQueueDriver($app->make(Dispatcher::class), (array) $app['config']['polyglot.async']),
                'laravel-native' => new NativeQueueDriver($app->make(Redis::class)),
            ],
            fn () => $app->make(ExecutionContext::class),
            $app->make('log'),
            new QueuedShadows($app->make(Dispatcher::class), (array) $app['config']['polyglot.shadow']),
            $app->make(Telemetry::class),
            $app['config']['polyglot.circuit.enabled'] ? new CircuitBreaker(
                $app->make(CacheFactory::class)->store($app['config']['polyglot.circuit.store']),
                (array) $app['config']['polyglot.circuit'],
                $app->make('log'),
                fn () => Date::now()->getTimestamp(),
            ) : null,
        ));
    }

    /**
     * Register the telemetry the executions are reported to.
     */
    protected function registerTelemetry(): void
    {
        $this->app->singleton(Telemetry::class, function (Application $app) {
            $config = $app['config']['polyglot.telemetry'] ?? [];

            $telemetry = [];

            if ($config['opentelemetry'] ?? false) {
                $telemetry[] = new OpenTelemetry(Globals::tracerProvider(), Globals::meterProvider());
            }

            if ($config['events'] ?? true) {
                $telemetry[] = new EventTelemetry($app->make('events'));
            }

            return new TelemetryStack($telemetry);
        });
    }

    /**
     * Register the execution context, scoped to each request and job.
     */
    protected function registerExecutionContext(): void
    {
        $this->app->scoped(ExecutionContext::class, function (Application $app) {
            $request = $app->bound('request') ? $app->make('request') : null;

            $context = ExecutionContext::create(static::correlationId($request))
                ->withTraceparent($request?->header('traceparent'))
                ->withCallerService($app['config']['polyglot.service_name'])
                ->withLocale($app->getLocale(), $app['config']['app.timezone']);

            if ($resolver = $app['config']['polyglot.context']) {
                return $app->make($resolver)($context, $request);
            }

            return $context;
        });
    }

    /**
     * Register the route native workers report completions to.
     */
    protected function registerCompletionRoute(): void
    {
        if (! $path = $this->app['config']['polyglot.completions.path']) {
            return;
        }

        $this->app['router']->post($path, CompletionController::class)
            ->middleware($this->app['config']['polyglot.completions.middleware'] ?? [])
            ->name('polyglot.completions');
    }

    /**
     * Build the registry from the configured contracts and handlers.
     */
    public static function buildRegistry(Application $app): Registry
    {
        $config = $app['config'];

        return RegistryBuilder::build($config['polyglot.manifests'], $config['polyglot.discover'], $config['polyglot.handlers']);
    }

    /**
     * Get the path of the cached registry.
     */
    public static function cachePath(Application $app): string
    {
        return $app->bootstrapPath('cache/polyglot.php');
    }

    /**
     * Get the incoming correlation id, if it is well-formed.
     */
    protected static function correlationId(?Request $request): ?string
    {
        $id = $request?->header('x-correlation-id') ?? $request?->header('x-request-id');

        return is_string($id) && preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $id) ? $id : null;
    }
}
