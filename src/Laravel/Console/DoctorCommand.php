<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as Http;
use OpenTelemetry\API\Trace\TracerProviderInterface;
use Polyglot\Bridge\Core\Contract\ContractManifest;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Bridge\Core\Routing\Resolver;
use Polyglot\Bridge\Core\Routing\Route;
use Polyglot\Bridge\Laravel\PolyglotServiceProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'polyglot:doctor')]
class DoctorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'polyglot:doctor
                            {--ping : Also check that the endpoints answer on their health path}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check the Polyglot configuration for problems';

    /**
     * The results of the checks.
     *
     * @var list<array{status: string, check: string, detail: string}>
     */
    protected array $results = [];

    /**
     * Execute the console command.
     */
    public function handle(Config $config, Registry $registry, Resolver $resolver, Http $http): int
    {
        $this->checkContracts($config);
        $this->checkRegistry($config, $registry, $resolver);
        $this->checkEndpoints($config, $http);
        $this->checkAsync($config, $registry, $resolver);
        $this->checkShadows($config, $registry, $resolver);
        $this->checkEnvironment($config);

        foreach ($this->results as $result) {
            $this->components->twoColumnDetail($result['check'].($result['detail'] ? " <fg=gray>{$result['detail']}</>" : ''), match ($result['status']) {
                'ok' => '<fg=green;options=bold>OK</>',
                'warn' => '<fg=yellow;options=bold>WARN</>',
                'fail' => '<fg=red;options=bold>FAIL</>',
            });
        }

        $failures = count(array_filter($this->results, fn (array $result) => $result['status'] === 'fail'));

        $this->newLine();

        if ($failures > 0) {
            $this->components->error("{$failures} check(s) failed.");

            return self::FAILURE;
        }

        $this->components->info('No problems found.');

        return self::SUCCESS;
    }

    /**
     * Check that every contract manifest can be read.
     */
    protected function checkContracts(Config $config): void
    {
        foreach ((array) $config->get('polyglot.manifests') as $manifest) {
            try {
                $count = count(ContractManifest::load($manifest));

                $this->report('ok', "Contracts [{$manifest}]", "{$count} operations");
            } catch (Throwable $e) {
                $this->report('fail', "Contracts [{$manifest}]", $e->getMessage());
            }
        }
    }

    /**
     * Check that every operation can be routed.
     */
    protected function checkRegistry(Config $config, Registry $registry, Resolver $resolver): void
    {
        if ($this->laravel->isProduction() && ! is_file(PolyglotServiceProvider::cachePath($this->laravel))) {
            $this->report('warn', 'Registry cache', 'run "php artisan polyglot:cache" when deploying');
        }

        foreach ($registry->operations() as $id => $operation) {
            if ($resolver->implementations($operation) === []) {
                $this->report('warn', "Operation [{$id}]", 'has no implementation yet');

                continue;
            }

            try {
                $route = $resolver->resolve($operation);

                $this->report('ok', "Operation [{$id}]", "routed to {$route->implementation}");
            } catch (PolyglotException $e) {
                $this->report('fail', "Operation [{$id}]", $e->getMessage());
            }
        }
    }

    /**
     * Check that the endpoints are reachable and their traffic is protected.
     */
    protected function checkEndpoints(Config $config, Http $http): void
    {
        foreach ((array) $config->get('polyglot.endpoints') as $name => $endpoint) {
            $url = (string) ($endpoint['url'] ?? '');

            if (($endpoint['driver'] ?? 'connect') === 'connect' && $url === '') {
                $this->report('fail', "Endpoint [{$name}]", 'has no url');

                continue;
            }

            if ($url !== '' && $this->laravel->isProduction() && $this->isUnencrypted($url)) {
                $this->report('warn', "Endpoint [{$name}]", 'sends traffic unencrypted, use https or a private network');
            }

            if ($url !== '' && empty($endpoint['token']) && ! $config->get('polyglot.tls.cert')) {
                $this->report('warn', "Endpoint [{$name}]", 'has no token and no client certificate, callers are not authenticated');
            }

            if ($this->option('ping') && isset($endpoint['health'])) {
                $this->ping($http, $name, rtrim($url, '/').$endpoint['health']);
            }
        }
    }

    /**
     * Check that native workers can report back and share the queue layout.
     */
    protected function checkAsync(Config $config, Registry $registry, Resolver $resolver): void
    {
        $native = array_filter($registry->operations(), function ($operation) use ($resolver) {
            [$rule] = $resolver->policy($operation);

            return $operation->async && array_diff(array_filter([$rule['use'], $rule['fallback'] ?? null, $rule['canary']['use'] ?? null]), [Route::LOCAL]) !== [];
        });

        if ($native === []) {
            return;
        }

        if (! $config->get('polyglot.completions.path') || ! $config->get('polyglot.completions.token')) {
            $this->report('fail', 'Completions', 'native workers need the completion route and its token');
        } else {
            $this->report('ok', 'Completions', 'route and token configured');
        }

        foreach ((array) $config->get('polyglot.endpoints') as $name => $endpoint) {
            if (($endpoint['queue']['driver'] ?? null) !== 'laravel-native') {
                continue;
            }

            $connection = $endpoint['queue']['connection'] ?? 'default';

            $prefix = $config->get("database.redis.{$connection}.options.prefix", $config->get('database.redis.options.prefix'));

            match (true) {
                ! $config->has("database.redis.{$connection}") => $this->report('fail', "Queue of [{$name}]", "Redis connection [{$connection}] is not configured"),
                filled($prefix) => $this->report('fail', "Queue of [{$name}]", "Redis connection [{$connection}] prefixes keys with [{$prefix}], native workers would not see the jobs"),
                default => $this->report('ok', "Queue of [{$name}]", "Redis connection [{$connection}]"),
            };
        }
    }

    /**
     * Check that shadow comparisons do not slow down responses.
     */
    protected function checkShadows(Config $config, Registry $registry, Resolver $resolver): void
    {
        foreach ($registry->operations() as $id => $operation) {
            [$rule] = $resolver->policy($operation);

            if (! isset($rule['shadow'])) {
                continue;
            }

            $connection = $config->get('polyglot.shadow.connection') ?? $config->get('queue.default');

            $connection === 'sync'
                ? $this->report('warn', "Shadow of [{$id}]", 'runs on the sync queue, before the response is sent')
                : $this->report('ok', "Shadow of [{$id}]", "compared on the [{$connection}] queue");
        }
    }

    /**
     * Check the settings that depend on the environment.
     */
    protected function checkEnvironment(Config $config): void
    {
        if (! extension_loaded('protobuf') && ! extension_loaded('bcmath')) {
            $this->report('fail', 'PHP extensions', 'install "protobuf" or "bcmath", protobuf needs one of them to encode timestamps as JSON');
        }

        if ($this->laravel->isProduction() && $config->get('polyglot.circuit.enabled')) {
            $store = $config->get('polyglot.circuit.store') ?? $config->get('cache.default');

            if (in_array($config->get("cache.stores.{$store}.driver"), ['array', 'file'], true)) {
                $this->report('warn', 'Circuit breaker', "the [{$store}] cache store is not shared between servers, use Redis");
            }
        }

        foreach (['ca', 'cert', 'key'] as $file) {
            if (($path = $config->get("polyglot.tls.{$file}")) && ! is_readable($path)) {
                $this->report('fail', 'TLS', "the {$file} file [{$path}] cannot be read");
            }
        }

        if ($this->laravel->isProduction() && $config->get('polyglot.strict')) {
            $this->report('warn', 'Strict mode', 'serializes every local call, disable it in production');
        }

        if ($config->get('polyglot.telemetry.opentelemetry') && ! interface_exists(TracerProviderInterface::class)) {
            $this->report('fail', 'OpenTelemetry', 'is enabled but "open-telemetry/api" is not installed');
        }
    }

    /**
     * Check that an endpoint answers on its health path.
     */
    protected function ping(Http $http, string $name, string $url): void
    {
        try {
            $status = $http->timeout(2)->get($url)->status();
        } catch (Throwable $e) {
            $this->report('fail', "Endpoint [{$name}]", "unreachable: {$e->getMessage()}");

            return;
        }

        $status < 400
            ? $this->report('ok', "Endpoint [{$name}]", "answered {$status}")
            : $this->report('fail', "Endpoint [{$name}]", "answered {$status}");
    }

    /**
     * Determine if the URL sends traffic unencrypted beyond the local machine.
     */
    protected function isUnencrypted(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'http' && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * Record the result of a check.
     */
    protected function report(string $status, string $check, string $detail = ''): void
    {
        $this->results[] = ['status' => $status, 'check' => $check, 'detail' => $detail];
    }
}
