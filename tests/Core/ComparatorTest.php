<?php

declare(strict_types=1);

use Google\Protobuf\Struct;
use Google\Protobuf\Timestamp;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Operation\OperationId;
use Polyglot\Bridge\Core\Shadow\Comparator;
use Polyglot\Contracts\Identity\User\V1\FindRequest;
use Polyglot\Contracts\Identity\User\V1\FindResponse;
use Polyglot\Contracts\Identity\User\V1\User;

function findOperation(array $compare = []): OperationDefinition
{
    return new OperationDefinition(
        OperationId::of('identity.user.find'), '/identity.user.v1.UserService/Find', FindRequest::class, FindResponse::class, 'v1', compare: $compare,
    );
}

function findResponse(array $attributes = []): FindResponse
{
    return new FindResponse(['user' => new User([
        'id' => 'u-1',
        'name' => 'Ana Pop',
        'created_at' => new Timestamp(['seconds' => 1000]),
        'updated_at' => new Timestamp(['seconds' => 2000]),
        ...$attributes,
    ])]);
}

it('finds no differences between equal messages', function () {
    expect(Comparator::differences(findOperation(), findResponse(), findResponse()))->toBe([]);
});

it('reports differences by protobuf field path', function () {
    $differences = Comparator::differences(findOperation(), findResponse(), findResponse(['name' => 'Ana Popescu', 'email' => 'ana@example.test']));

    expect($differences)->toBe([
        'user.email' => ['expected' => null, 'actual' => 'ana@example.test'],
        'user.name' => ['expected' => 'Ana Pop', 'actual' => 'Ana Popescu'],
    ]);
});

it('ignores the fields the contract declares volatile', function () {
    $rules = [['path' => 'user.updated_at', 'ignore' => true]];

    expect(Comparator::differences(findOperation($rules), findResponse(), findResponse(['updated_at' => new Timestamp(['seconds' => 9])])))->toBe([]);
});

function document(string $json): Struct
{
    $document = new Struct;

    $document->mergeFromJsonString($json);

    return $document;
}

function compareDocuments(array $rules, string $expected, string $actual): array
{
    $definition = new OperationDefinition(OperationId::of('reporting.document.read'), '/x', Struct::class, Struct::class, 'v1', compare: $rules);

    return array_keys(Comparator::differences($definition, document($expected), document($actual)));
}

it('compares repeated fields in order unless declared unordered', function (array $rules, array $fields) {
    expect(compareDocuments($rules, '{"tags":["a","b"]}', '{"tags":["b","a"]}'))->toBe($fields);
})->with([
    'ordered' => [[], ['tags[0]', 'tags[1]']],
    'unordered' => [[['path' => 'tags', 'unordered' => true]], []],
]);

it('reports repeated fields of different lengths as a whole', function () {
    expect(compareDocuments([], '{"tags":["a"]}', '{"tags":["a","b"]}'))->toBe(['tags']);
});

it('accepts numeric differences within the declared tolerance', function (float $actual, array $fields) {
    $rules = [['path' => 'total', 'tolerance' => 0.01]];

    expect(compareDocuments($rules, '{"total":10.00}', json_encode(['total' => $actual])))->toBe($fields);
})->with([
    'within tolerance' => [10.005, []],
    'beyond tolerance' => [10.5, ['total']],
]);

it('never ignores what the contract does not declare', function () {
    expect(compareDocuments([['path' => 'total', 'ignore' => true]], '{"total":1,"count":1}', '{"total":2,"count":2}'))->toBe(['count']);
});
