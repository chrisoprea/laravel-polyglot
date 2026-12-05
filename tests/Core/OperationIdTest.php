<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Operation\OperationId;

it('accepts language-neutral identities', function (string $id) {
    expect((string) OperationId::of($id))->toBe($id);
})->with([
    'identity.user.find',
    'accounting.invoice.create',
    'documents.archive.generate',
    'notifications.message.dispatch',
    'billing.v2_ledger.entry.reverse',
]);

it('rejects malformed identities', function (string $id) {
    OperationId::of($id);
})->with([
    'identity.user',          // too few segments
    'Identity.user.find',     // uppercase
    'identity..find',
    'identity.user.find.',
    '1identity.user.find',
    'identity-user.find.x',
    '',
])->throws(InvalidArgumentException::class);

it('rejects runtime or transport inside the identity', function (string $id) {
    OperationId::of($id);
})->with([
    'identity.user.find.php',
    'go.identity.user',
    'identity.grpc.find',
])->throws(InvalidArgumentException::class, 'may not name a runtime or transport');

it('exposes domain and service for module-level policies', function () {
    $id = OperationId::of('accounting.invoice.create');

    expect($id->domain())->toBe('accounting')
        ->and($id->service())->toBe('accounting.invoice')
        ->and($id->equals(OperationId::of('accounting.invoice.create')))->toBeTrue();
});
