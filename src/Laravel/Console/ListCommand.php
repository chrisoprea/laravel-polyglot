<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Console;

use Illuminate\Console\Command;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Bridge\Core\Routing\Resolver;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'polyglot:list')]
class ListCommand extends Command
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'polyglot:list';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List all operations with their implementations and routes';

    /**
     * Execute the console command.
     */
    public function handle(Registry $registry, Resolver $resolver): void
    {
        $rows = array_map(
            fn (OperationDefinition $operation) => $this->row($registry, $resolver, $operation),
            array_values($registry->operations()),
        );

        $this->table(['Operation', 'Contract', 'Mode', 'Side effects', 'Implementations', 'Route', 'PHP handler', 'Listeners'], $rows);
    }

    /**
     * Get the table row of an operation.
     *
     * @return list<string>
     */
    protected function row(Registry $registry, Resolver $resolver, OperationDefinition $operation): array
    {
        $handler = $registry->handler($operation->id);

        return [
            $operation->id->value,
            $operation->contractVersion,
            $operation->async ? 'async' : 'sync',
            $operation->sideEffects->value,
            implode(', ', $resolver->implementations($operation)) ?: '<comment>none</comment>',
            $this->route($resolver, $operation),
            $handler ? "{$handler['class']}@{$handler['method']}" : '-',
            $operation->async ? (string) count($registry->listeners($operation->id)) : '-',
        ];
    }

    /**
     * Describe the route the operation currently takes.
     */
    protected function route(Resolver $resolver, OperationDefinition $operation): string
    {
        try {
            $route = $resolver->resolve($operation);
        } catch (PolyglotException $e) {
            return "<error>{$e->getMessage()}</error>";
        }

        $fallback = $route->fallback ? " → {$route->fallback}" : '';
        $shadow = $route->shadow ? ", shadow: {$route->shadow}" : '';

        return "{$route->implementation}{$fallback} ({$route->reason}{$shadow})";
    }
}
