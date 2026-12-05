<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Tests\Fixtures\Identity;

use Polyglot\Contracts\Identity\User\V1\ExportResponse;
use Polyglot\Bridge\Attributes\OnCompletion;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Error\PolyglotException;

final class ExportListener
{
    /** @var list<array{on: string, requestId: string, value: mixed, correlationId: string}> */
    public static array $received = [];

    #[OnCompletion('identity.user.export')]
    public function exported(ExportResponse $result, string $requestId, ExecutionContext $context): void
    {
        self::$received[] = ['on' => 'success', 'requestId' => $requestId, 'value' => $result, 'correlationId' => $context->correlationId];
    }

    #[OnCompletion('identity.user.export')]
    public function failed(PolyglotException $error, string $requestId, ExecutionContext $context): void
    {
        self::$received[] = ['on' => 'failure', 'requestId' => $requestId, 'value' => $error, 'correlationId' => $context->correlationId];
    }
}
