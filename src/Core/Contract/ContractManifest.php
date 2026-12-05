<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Contract;

use JsonException;
use LogicException;
use Polyglot\Bridge\Core\Operation\OperationId;

final class ContractManifest
{
    /**
     * The descriptor key of the operation method option.
     */
    private const OPTION = '[polyglot.options.v1.operation]';

    /**
     * Load the operations declared in a descriptor set.
     *
     * @return array<string, OperationDefinition>
     *
     * @throws JsonException
     */
    public static function load(string $path): array
    {
        if (! is_file($path)) {
            throw new LogicException("Contract manifest [{$path}] not found.");
        }

        $set = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $prefix = static::namespacePrefix(dirname($path).'/composer.json');

        $namespaces = static::namespaces($set['file'] ?? []);

        $operations = [];

        foreach ($set['file'] ?? [] as $file) {
            foreach ($file['service'] ?? [] as $service) {
                foreach ($service['method'] ?? [] as $method) {
                    if (! isset($method['options'][static::OPTION])) {
                        continue;
                    }

                    $definition = static::definition($file['package'] ?? '', $service['name'], $method, $namespaces, $prefix);

                    if (isset($operations[$definition->id->value])) {
                        throw new LogicException("Operation [{$definition->id}] is declared more than once.");
                    }

                    $operations[$definition->id->value] = $definition;
                }
            }
        }

        ksort($operations);

        return $operations;
    }

    /**
     * Create the operation definition for an RPC method.
     *
     * @param  array<string, mixed>  $method
     * @param  array<string, string>  $namespaces
     */
    protected static function definition(string $package, string $service, array $method, array $namespaces, string $prefix): OperationDefinition
    {
        $options = $method['options'][static::OPTION];

        return new OperationDefinition(
            id: OperationId::of($options['id'] ?? ''),
            procedure: "/{$package}.{$service}/{$method['name']}",
            inputClass: static::messageClass($method['inputType'], $namespaces, $prefix),
            outputClass: static::messageClass($method['outputType'], $namespaces, $prefix),
            contractVersion: static::version($package),
            async: ($options['mode'] ?? '') === 'EXECUTION_MODE_ASYNC',
            sideEffects: SideEffects::fromProto($options['sideEffects'] ?? null),
            shadowSafe: (bool) ($options['shadowSafe'] ?? false),
            defaultTimeoutMs: (int) ($options['defaultTimeoutMs'] ?? 0),
            requiresIdempotencyKey: (bool) ($options['requiresIdempotencyKey'] ?? false),
            requiredScopes: array_values($options['requiredScopes'] ?? []),
            maxRequestBytes: (int) ($options['maxRequestBytes'] ?? 0),
            compare: array_values($options['compare'] ?? []),
        );
    }

    /**
     * Get the PHP namespace each package declares with the "php_namespace" option.
     *
     * @param  list<array<string, mixed>>  $files
     * @return array<string, string>
     */
    protected static function namespaces(array $files): array
    {
        $namespaces = [];

        foreach ($files as $file) {
            if (isset($file['package'], $file['options']['phpNamespace'])) {
                $namespaces[$file['package']] = trim($file['options']['phpNamespace'], '\\');
            }
        }

        return $namespaces;
    }

    /**
     * Resolve the generated PHP class of a protobuf message.
     *
     * A package's "php_namespace" option wins. Otherwise domain packages are
     * generated under the contracts namespace prefix, while the bridge's own
     * "polyglot.*" packages are not.
     *
     * @param  array<string, string>  $namespaces
     */
    protected static function messageClass(string $type, array $namespaces, string $prefix): string
    {
        $type = ltrim($type, '.');

        $package = substr($type, 0, (int) strrpos($type, '.'));

        if (isset($namespaces[$package])) {
            $class = $namespaces[$package].'\\'.substr($type, strlen($package) + 1);
        } else {
            $class = implode('\\', array_map(ucfirst(...), explode('.', $type)));

            if ($prefix !== '' && ! str_starts_with($type, 'polyglot.')) {
                $class = $prefix.'\\'.$class;
            }
        }

        if (! class_exists($class)) {
            throw new LogicException("Message class [{$class}] for [{$type}] not found. Regenerate the contracts.");
        }

        return $class;
    }

    /**
     * Get the namespace prefix recorded in the contracts package.
     */
    protected static function namespacePrefix(string $composerJson): string
    {
        if (! is_file($composerJson)) {
            return '';
        }

        $composer = json_decode((string) file_get_contents($composerJson), true);

        return trim((string) ($composer['extra']['polyglot']['php-namespace-prefix'] ?? ''), '\\');
    }

    /**
     * Get the contract version from the last package segment ("v1").
     */
    protected static function version(string $package): string
    {
        $segment = substr((string) strrchr('.'.$package, '.'), 1);

        return preg_match('/^v\d+/', $segment) === 1 ? $segment : 'v0';
    }
}
