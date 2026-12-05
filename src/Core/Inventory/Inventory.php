<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Inventory;

use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Bridge\Core\Routing\Resolver;
use Polyglot\Bridge\Core\Routing\Route;

class Inventory
{
    /**
     * The operation runs on PHP only.
     */
    public const STAGE_PHP = 'php';

    /**
     * The operation is moving: PHP still serves, backs up or checks it.
     */
    public const STAGE_MIGRATING = 'migrating';

    /**
     * The operation runs natively and no longer depends on PHP.
     */
    public const STAGE_NATIVE = 'native';

    /**
     * Create a new inventory instance.
     */
    public function __construct(
        protected Registry $registry,
        protected Resolver $resolver,
    ) {
    }

    /**
     * Get the inventory of every operation, ordered by id.
     *
     * @return array{operations: array<string, array<string, mixed>>}
     */
    public function toArray(): array
    {
        $operations = $this->registry->operations();

        ksort($operations);

        return ['operations' => array_map($this->operation(...), $operations)];
    }

    /**
     * Get the inventory entry of an operation.
     *
     * @return array<string, mixed>
     */
    protected function operation(OperationDefinition $operation): array
    {
        [$rule, $source] = $this->resolver->policy($operation);

        $handler = $this->registry->handler($operation->id);

        $route = [
            'source' => $source,
            'use' => $rule['use'],
            'fallback' => $rule['fallback'] ?? null,
            'canary' => isset($rule['canary']) ? $this->canary($rule['canary']) : null,
            'shadow' => isset($rule['shadow']) ? $this->shadow($rule['shadow']) : null,
        ];

        return [
            'contract' => $operation->contractVersion,
            'mode' => $operation->async ? 'async' : 'sync',
            'side_effects' => $operation->sideEffects->value,
            'shadow_safe' => $operation->shadowSafe,
            'implementations' => $this->resolver->implementations($operation),
            'php_handler' => $handler ? "{$handler['class']}@{$handler['method']}" : null,
            'route' => $route,
            'stage' => static::stage($route),
        ];
    }

    /**
     * Get the migration stage of a route.
     *
     * @param  array<string, mixed>  $route
     */
    public static function stage(array $route): string
    {
        if ($route['use'] === Route::LOCAL) {
            return $route['canary'] === null && $route['shadow'] === null ? static::STAGE_PHP : static::STAGE_MIGRATING;
        }

        $reliesOnPhp = $route['fallback'] === Route::LOCAL
            || ($route['canary']['use'] ?? null) === Route::LOCAL
            || ($route['shadow']['use'] ?? null) === Route::LOCAL;

        return $reliesOnPhp ? static::STAGE_MIGRATING : static::STAGE_NATIVE;
    }

    /**
     * Get the canary of a route, with its defaults.
     *
     * @param  array<string, mixed>  $canary
     * @return array{use: string, percentage: int|float, by: string}
     */
    protected function canary(array $canary): array
    {
        return [
            'use' => $canary['use'],
            'percentage' => $canary['percentage'] ?? 0,
            'by' => $canary['by'] ?? 'correlation',
        ];
    }

    /**
     * Get the shadow of a route, with its defaults.
     *
     * @param  string|array<string, mixed>  $shadow
     * @return array{use: string, percentage: int|float}
     */
    protected function shadow(string|array $shadow): array
    {
        $shadow = is_string($shadow) ? ['use' => $shadow] : $shadow;

        return [
            'use' => $shadow['use'],
            'percentage' => $shadow['percentage'] ?? 100,
        ];
    }
}
