<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Tests\Fixtures\Identity;

use Polyglot\Contracts\Identity\User\V1\ExportRequest;
use Polyglot\Contracts\Identity\User\V1\ExportResponse;
use Polyglot\Contracts\Identity\User\V1\FindRequest;
use Polyglot\Bridge\Attributes\Handles;
use Polyglot\Bridge\Attributes\MapError;
use Polyglot\Bridge\Core\Error\ErrorCode;

#[Handles('identity.user.export')]
#[MapError(UserNotFound::class, ErrorCode::NotFound, 'user.not_found')]
final class ExportUser
{
    public function __construct(private readonly FindUser $find)
    {
    }

    public function __invoke(ExportRequest $request): ExportResponse
    {
        $user = ($this->find)(new FindRequest(['user_id' => $request->getUserId()]))->getUser();
        $line = "{$user->getId()},{$user->getEmail()},{$user->getName()}\n";

        return new ExportResponse([
            'user_id' => $user->getId(),
            'location' => "exports/{$user->getId()}.csv",
            'size' => strlen($line),
        ]);
    }
}
