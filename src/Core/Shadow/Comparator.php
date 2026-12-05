<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Shadow;

use Google\Protobuf\Internal\Message;
use Google\Protobuf\PrintOptions;
use Polyglot\Bridge\Core\Contract\OperationDefinition;

class Comparator
{
    /**
     * Get the differences between two outputs of an operation.
     *
     * Fields are addressed by their protobuf names, e.g. "user.created_at",
     * and compared under the rules the contract declares for them.
     *
     * @return array<string, array{expected: mixed, actual: mixed}>
     */
    public static function differences(OperationDefinition $operation, Message $expected, Message $actual): array
    {
        $rules = array_column($operation->compare, null, 'path');

        $differences = [];

        static::compare(static::normalize($expected), static::normalize($actual), '', '', $rules, $differences);

        return $differences;
    }

    /**
     * Compare two values, recording every difference by its path.
     *
     * @param  array<string, array<string, mixed>>  $rules
     * @param  array<string, array{expected: mixed, actual: mixed}>  $differences
     */
    protected static function compare(mixed $expected, mixed $actual, string $path, string $field, array $rules, array &$differences): void
    {
        $rule = $rules[$field] ?? [];

        if ($rule['ignore'] ?? false) {
            return;
        }

        if (is_array($expected) && is_array($actual) && array_is_list($expected) === array_is_list($actual)) {
            array_is_list($expected)
                ? static::compareLists($expected, $actual, $path, $field, $rules, $differences, $rule['unordered'] ?? false)
                : static::compareMaps($expected, $actual, $path, $field, $rules, $differences);

            return;
        }

        if (isset($rule['tolerance']) && is_numeric($expected) && is_numeric($actual)
            && abs((float) $expected - (float) $actual) <= (float) $rule['tolerance']) {
            return;
        }

        if ($expected !== $actual) {
            $differences[$path] = ['expected' => $expected, 'actual' => $actual];
        }
    }

    /**
     * Compare two repeated fields.
     *
     * @param  list<mixed>  $expected
     * @param  list<mixed>  $actual
     * @param  array<string, array<string, mixed>>  $rules
     * @param  array<string, array{expected: mixed, actual: mixed}>  $differences
     */
    protected static function compareLists(array $expected, array $actual, string $path, string $field, array $rules, array &$differences, bool $unordered): void
    {
        if (count($expected) !== count($actual)) {
            $differences[$path] = ['expected' => $expected, 'actual' => $actual];

            return;
        }

        if ($unordered) {
            [$expected, $actual] = [static::sorted($expected), static::sorted($actual)];
        }

        foreach ($expected as $index => $value) {
            static::compare($value, $actual[$index], "{$path}[{$index}]", $field, $rules, $differences);
        }
    }

    /**
     * Compare two messages or maps.
     *
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $actual
     * @param  array<string, array<string, mixed>>  $rules
     * @param  array<string, array{expected: mixed, actual: mixed}>  $differences
     */
    protected static function compareMaps(array $expected, array $actual, string $path, string $field, array $rules, array &$differences): void
    {
        $keys = array_unique([...array_keys($expected), ...array_keys($actual)]);

        sort($keys);

        foreach ($keys as $key) {
            static::compare(
                $expected[$key] ?? null,
                $actual[$key] ?? null,
                ltrim("{$path}.{$key}", '.'),
                ltrim("{$field}.{$key}", '.'),
                $rules,
                $differences,
            );
        }
    }

    /**
     * Sort a list by the canonical form of its elements.
     *
     * @param  list<mixed>  $values
     * @return list<mixed>
     */
    protected static function sorted(array $values): array
    {
        usort($values, fn ($a, $b) => strcmp((string) json_encode($a), (string) json_encode($b)));

        return $values;
    }

    /**
     * Get the canonical JSON form of a message.
     *
     * @return array<string, mixed>
     */
    protected static function normalize(Message $message): array
    {
        return json_decode($message->serializeToJsonString(PrintOptions::PRESERVE_PROTO_FIELD_NAMES), true) ?: [];
    }
}
