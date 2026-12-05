<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Inventory\Inventory;

it('derives the migration stage from the route', function (array $route, string $stage) {
    expect(Inventory::stage([...['fallback' => null, 'canary' => null, 'shadow' => null], ...$route]))->toBe($stage);
})->with([
    'php only' => [['use' => 'php'], 'php'],
    'php with a canary' => [['use' => 'php', 'canary' => ['use' => 'go']], 'migrating'],
    'php shadowed' => [['use' => 'php', 'shadow' => ['use' => 'go']], 'migrating'],
    'native backed by php' => [['use' => 'go', 'fallback' => 'php'], 'migrating'],
    'native checked against php' => [['use' => 'go', 'shadow' => ['use' => 'php']], 'migrating'],
    'native with a native canary' => [['use' => 'go', 'canary' => ['use' => 'rust']], 'native'],
    'native only' => [['use' => 'go'], 'native'],
]);
