<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Registry;

use LogicException;
use Polyglot\Bridge\Attributes\Handles;
use Polyglot\Bridge\Attributes\MapError;
use Polyglot\Bridge\Attributes\OnCompletion;
use Polyglot\Bridge\Core\Contract\ContractManifest;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\PolyglotException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

class RegistryBuilder
{
    /**
     * Build the registry from the contracts and the attributed PHP classes.
     *
     * Manifests that have not been generated yet are skipped, so installing
     * the bridge never breaks an application before it declares a contract.
     *
     * @param  list<string>  $manifests
     * @param  list<string>  $directories
     * @param  list<class-string>  $classes
     *
     * @throws \LogicException
     */
    public static function build(array $manifests, array $directories = [], array $classes = []): Registry
    {
        $operations = [];

        foreach (array_filter($manifests, is_file(...)) as $manifest) {
            $operations += ContractManifest::load($manifest);
        }

        $handlers = [];
        $listeners = [];

        foreach (array_unique([...$classes, ...static::discover($directories)]) as $class) {
            foreach (static::handlersOf($class) as $id => $handler) {
                $operation = static::operation($operations, $id, "{$class}::{$handler['method']}");

                if (isset($handlers[$id])) {
                    throw new LogicException("Operation [{$id}] is handled by both [{$handlers[$id]['class']}] and [{$class}].");
                }

                static::ensureHandlerSignature($operation, $class, $handler['method']);

                $handlers[$id] = $handler;
            }

            foreach (static::listenersOf($class) as [$id, $method]) {
                $listeners[$id][] = static::listener(
                    static::operation($operations, $id, "{$class}::{$method->getName()}"), $class, $method,
                );
            }
        }

        ksort($handlers);
        ksort($listeners);

        return new Registry($operations, $handlers, $listeners);
    }

    /**
     * Find the classes in the given directories that use the attributes.
     *
     * Files are only read, never loaded, unless they mention an attribute.
     *
     * @param  list<string>  $directories
     * @return list<class-string>
     */
    public static function discover(array $directories): array
    {
        $classes = [];

        foreach (array_filter($directories, is_dir(...)) as $directory) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getExtension() === 'php' && $class = static::attributedClass((string) file_get_contents($file->getPathname()))) {
                    $classes[] = $class;
                }
            }
        }

        sort($classes);

        return $classes;
    }

    /**
     * Get the class declared in the source if it uses the attributes.
     */
    protected static function attributedClass(string $source): ?string
    {
        if (! str_contains($source, 'Handles(') && ! str_contains($source, 'OnCompletion(')) {
            return null;
        }

        if (! preg_match('/^namespace\s+([^;]+);/m', $source, $namespace)
            || ! preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*class\s+(\w+)/m', $source, $class)) {
            return null;
        }

        return $namespace[1].'\\'.$class[1];
    }

    /**
     * Get the operation a class member refers to.
     *
     * @param  array<string, OperationDefinition>  $operations
     */
    protected static function operation(array $operations, string $id, string $member): OperationDefinition
    {
        return $operations[$id] ?? throw new LogicException("[{$member}] refers to operation [{$id}], which no contract declares.");
    }

    /**
     * Get the #[Handles] handlers declared by a class.
     *
     * @return array<string, array{class: class-string, method: string, errors: list<array<string, mixed>>}>
     */
    protected static function handlersOf(string $class): array
    {
        $reflection = new ReflectionClass($class);

        $classErrors = static::errorMaps($reflection->getAttributes(MapError::class));

        $handlers = [];

        foreach ($reflection->getAttributes(Handles::class) as $attribute) {
            $handlers[$attribute->newInstance()->operation] = ['class' => $class, 'method' => '__invoke', 'errors' => $classErrors];
        }

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(Handles::class) as $attribute) {
                $handlers[$attribute->newInstance()->operation] = [
                    'class' => $class,
                    'method' => $method->getName(),
                    'errors' => [...static::errorMaps($method->getAttributes(MapError::class)), ...$classErrors],
                ];
            }
        }

        return $handlers;
    }

    /**
     * Get the #[OnCompletion] methods declared by a class.
     *
     * @return list<array{string, \ReflectionMethod}>
     */
    protected static function listenersOf(string $class): array
    {
        $listeners = [];

        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(OnCompletion::class) as $attribute) {
                $listeners[] = [$attribute->newInstance()->operation, $method];
            }
        }

        return $listeners;
    }

    /**
     * Create the registry entry for a completion listener.
     *
     * @return array{class: class-string, method: string, on: 'success'|'failure', parameter: string}
     */
    protected static function listener(OperationDefinition $operation, string $class, ReflectionMethod $method): array
    {
        $member = "{$class}::{$method->getName()}";

        if (! $operation->async) {
            throw new LogicException("[{$member}] listens to [{$operation->id}], which is not asynchronous.");
        }

        $parameter = $method->getParameters()[0] ?? null;
        $type = $parameter?->getType();

        $on = match ($type instanceof ReflectionNamedType ? $type->getName() : null) {
            $operation->outputClass => 'success',
            PolyglotException::class => 'failure',
            default => throw new LogicException("[{$member}] must accept [{$operation->outputClass}] or [".PolyglotException::class.'] first.'),
        };

        return ['class' => $class, 'method' => $method->getName(), 'on' => $on, 'parameter' => $parameter->getName()];
    }

    /**
     * Get the error maps declared by the given attributes.
     *
     * @param  list<\ReflectionAttribute<\Polyglot\Bridge\Attributes\MapError>>  $attributes
     * @return list<array{exception: class-string<\Throwable>, code: int, reason: string, retryable: bool}>
     */
    protected static function errorMaps(array $attributes): array
    {
        return array_map(function (ReflectionAttribute $attribute) {
            $map = $attribute->newInstance();

            return ['exception' => $map->exception, 'code' => $map->code->value, 'reason' => $map->reason, 'retryable' => $map->retryable];
        }, $attributes);
    }

    /**
     * Ensure the handler accepts the input message and returns the output message.
     *
     * @throws \LogicException
     */
    protected static function ensureHandlerSignature(OperationDefinition $operation, string $class, string $method): void
    {
        if (! method_exists($class, $method)) {
            throw new LogicException("[{$class}] handles [{$operation->id}] but has no [{$method}] method.");
        }

        $reflection = new ReflectionMethod($class, $method);

        $input = ($reflection->getParameters()[0] ?? null)?->getType();
        $output = $reflection->getReturnType();

        if (! $input instanceof ReflectionNamedType || $input->getName() !== $operation->inputClass
            || ! $output instanceof ReflectionNamedType || $output->getName() !== $operation->outputClass) {
            throw new LogicException("[{$class}::{$method}] must have the signature ({$operation->inputClass}): {$operation->outputClass}.");
        }
    }
}
