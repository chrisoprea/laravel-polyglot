<?php

declare(strict_types=1);

use Polyglot\Contracts\Identity\User\V1\FindRequest;
use Polyglot\Contracts\Identity\User\V1\FindResponse;
use Polyglot\Contracts\Identity\User\V1\User;
use Polyglot\Bridge\Attributes\Handles;
use Polyglot\Bridge\Attributes\OnCompletion;
use Polyglot\Bridge\Core\Contract\SideEffects;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Bridge\Core\Registry\RegistryBuilder;
use Polyglot\Bridge\Tests\Fixtures\Identity\FindUser;
use Polyglot\Bridge\Tests\TestCase;

it('reads operation metadata from the contracts', function () {
    $op = RegistryBuilder::build([TestCase::MANIFEST])->definition('identity.user.find');

    expect($op->procedure)->toBe('/identity.user.v1.UserService/Find')
        ->and($op->inputClass)->toBe(FindRequest::class)
        ->and($op->outputClass)->toBe(FindResponse::class)
        ->and($op->contractVersion)->toBe('v1')
        ->and($op->sideEffects)->toBe(SideEffects::None)
        ->and($op->shadowSafe)->toBeTrue()
        ->and($op->defaultTimeoutMs)->toBe(2000)
        ->and($op->compare)->toBe([['path' => 'user.updated_at', 'ignore' => true]]);
});

it('discovers #[Handles] classes and their #[MapError] maps', function () {
    $registry = RegistryBuilder::build([TestCase::MANIFEST], [__DIR__.'/../Fixtures']);

    expect($registry->handler('identity.user.find'))
        ->toMatchArray(['class' => FindUser::class, 'method' => '__invoke'])
        ->and($registry->handler('identity.user.find')['errors'])->toHaveCount(2);
});

it('survives a cache round trip', function () {
    $registry = RegistryBuilder::build([TestCase::MANIFEST], [__DIR__.'/../Fixtures']);

    expect(Registry::fromArray($registry->toArray())->toArray())->toBe($registry->toArray());
});

it('rejects a handler whose signature drifts from the contract', function () {
    RegistryBuilder::build([TestCase::MANIFEST], classes: [WrongSignature::class]);
})->throws(LogicException::class, 'must have the signature');

it('rejects a handler for an operation no contract declares', function () {
    RegistryBuilder::build([TestCase::MANIFEST], classes: [NoContract::class]);
})->throws(LogicException::class, 'which no contract declares');

it('reads the execution mode and #[OnCompletion] listeners', function () {
    $registry = RegistryBuilder::build([TestCase::MANIFEST], [__DIR__.'/../Fixtures']);

    expect($registry->definition('identity.user.export')->async)->toBeTrue()
        ->and($registry->definition('identity.user.find')->async)->toBeFalse()
        ->and($registry->listeners('identity.user.export'))->toHaveCount(2);
});

it('rejects completion listeners that do not fit the contract', function (string $class, string $message) {
    expect(fn () => RegistryBuilder::build([TestCase::MANIFEST], classes: [$class]))->toThrow(LogicException::class, $message);
})->with([
    'synchronous operation' => [ListensToSync::class, 'is not asynchronous'],
    'wrong result type' => [ListensWithWrongType::class, 'must accept'],
]);

final class ListensToSync
{
    #[OnCompletion('identity.user.find')]
    public function found(FindResponse $result): void
    {
    }
}

final class ListensWithWrongType
{
    #[OnCompletion('identity.user.export')]
    public function exported(FindResponse $result): void
    {
    }
}

final class WrongSignature
{
    #[Handles('identity.user.find')]
    public function find(FindRequest $request): User
    {
        return new User();
    }
}

#[Handles('identity.user.delete')]
final class NoContract
{
    public function __invoke(FindRequest $request): FindResponse
    {
        return new FindResponse();
    }
}

it('resolves message classes through the php_namespace option of their package', function () {
    $set = json_decode(file_get_contents(TestCase::MANIFEST), true);

    foreach ($set['file'] as &$file) {
        if ($file['package'] === 'identity.user.v1') {
            $file['options']['phpNamespace'] = 'Polyglot\Contracts\Identity\User\V1';
        }
    }

    $directory = sys_get_temp_dir().'/polyglot-'.bin2hex(random_bytes(4));
    mkdir($directory);
    file_put_contents($manifest = "{$directory}/descriptor.json", json_encode($set));

    $op = RegistryBuilder::build([$manifest])->definition('identity.user.find');

    unlink($manifest);
    rmdir($directory);

    expect($op->inputClass)->toBe(FindRequest::class)->and($op->outputClass)->toBe(FindResponse::class);
});
