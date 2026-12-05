<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Tests\Fixtures;

use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Driver\Http\TransportFailure;

class FakeNativeService implements HttpTransport
{
    /**
     * The requests the service received.
     *
     * @var list<array{url: string, headers: array<string, string>}>
     */
    public array $requests = [];

    public function __construct(
        public string $name = 'Ana Pop',
        public ?TransportFailure $failure = null,
    ) {
    }

    public function post(string $url, array $headers, string $body, float $timeout): array
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers];

        if ($this->failure) {
            throw $this->failure;
        }

        return ['status' => 200, 'body' => json_encode(['user' => [
            'id' => 'u-1',
            'email' => 'ana@example.test',
            'name' => $this->name,
            'emailVerifiedAt' => '2026-01-10T09:00:00Z',
            'createdAt' => '2025-11-02T08:30:00Z',
            'updatedAt' => '2027-01-01T00:00:00Z',
        ]])];
    }
}
