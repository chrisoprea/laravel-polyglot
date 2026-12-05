<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Tests\Fixtures;

use Psr\Log\AbstractLogger;
use Stringable;

class RecordingLogger extends AbstractLogger
{
    /**
     * The records that were logged.
     *
     * @var list<array{level: mixed, message: string, context: array<string, mixed>}>
     */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
