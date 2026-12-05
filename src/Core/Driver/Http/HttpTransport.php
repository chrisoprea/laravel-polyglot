<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Driver\Http;

interface HttpTransport
{
    /**
     * Send a POST request with a per-request timeout.
     *
     * @param  array<string, string>  $headers
     * @return array{status: int, body: string}
     *
     * @throws \Polyglot\Bridge\Core\Driver\Http\TransportFailure
     */
    public function post(string $url, array $headers, string $body, float $timeout): array;
}
