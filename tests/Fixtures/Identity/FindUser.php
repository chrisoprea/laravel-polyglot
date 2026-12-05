<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Tests\Fixtures\Identity;

use DateTime;
use Google\Protobuf\Timestamp;
use Polyglot\Contracts\Identity\User\V1\FindRequest;
use Polyglot\Contracts\Identity\User\V1\FindResponse;
use Polyglot\Contracts\Identity\User\V1\User;
use InvalidArgumentException;
use Polyglot\Bridge\Attributes\Handles;
use Polyglot\Bridge\Attributes\MapError;
use Polyglot\Bridge\Core\Error\ErrorCode;

#[Handles('identity.user.find')]
#[MapError(UserNotFound::class, ErrorCode::NotFound, 'user.not_found')]
#[MapError(InvalidArgumentException::class, ErrorCode::InvalidArgument, 'request.invalid')]
final class FindUser
{
    public function __invoke(FindRequest $request): FindResponse
    {
        $id = $request->getUserId();

        if ($id === '' || strlen($id) > 64) {
            throw new InvalidArgumentException('user_id must be 1..64 chars');
        }

        $users = json_decode((string) file_get_contents(__DIR__.'/../../../examples/fixtures/users.json'), true);
        $row = current(array_filter($users, fn (array $u) => $u['id'] === $id)) ?: throw new UserNotFound($id);

        return new FindResponse(['user' => new User([
            'id' => $row['id'],
            'email' => $row['email'],
            'name' => $row['name'],
            'email_verified_at' => self::ts($row['email_verified_at']),
            'created_at' => self::ts($row['created_at']),
            'updated_at' => self::ts($row['updated_at']),
        ])]);
    }

    private static function ts(?string $value): ?Timestamp
    {
        if ($value === null) {
            return null;
        }

        $ts = new Timestamp();
        $ts->fromDateTime(new DateTime($value));

        return $ts;
    }
}
