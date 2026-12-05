<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Async;

use Polyglot\Envelope\V1\Envelope;
use UnexpectedValueException;

class NativeJobPayload
{
    /**
     * The payload format shared by Laravel Go and Laravel Rust workers.
     */
    public const VERSION = 1;

    /**
     * Encode the envelope as a native job named after its operation.
     *
     * @throws \JsonException
     */
    public static function encode(Envelope $envelope): string
    {
        return json_encode([
            'version' => static::VERSION,
            'id' => $envelope->getId(),
            'job' => $envelope->getOperation(),
            'data' => ['envelope' => base64_encode($envelope->serializeToString())],
            'dispatched_at' => time(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Decode the envelope carried by a native job.
     *
     * @throws \JsonException
     * @throws \UnexpectedValueException
     */
    public static function decode(string $payload): Envelope
    {
        $job = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);

        if (($job['version'] ?? null) !== static::VERSION) {
            throw new UnexpectedValueException('Unsupported native job payload version.');
        }

        $bytes = base64_decode($job['data']['envelope'] ?? '', true);

        if ($bytes === false) {
            throw new UnexpectedValueException('The job envelope is not valid base64.');
        }

        $envelope = new Envelope;

        $envelope->mergeFromString($bytes);

        return $envelope;
    }
}
