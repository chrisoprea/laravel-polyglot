<?php

declare(strict_types=1);

use Polyglot\Bridge\Core\Driver\Http\GuzzleTransport;
use Polyglot\Bridge\Core\Driver\Http\TransportFailure;

function transportFailure(string $url, float $timeout = 0.5): ?string
{
    try {
        (new GuzzleTransport)->post($url, [], '{}', $timeout);
    } catch (TransportFailure $e) {
        return $e->kind;
    }

    return null;
}

it('reports a refused connection as never sent', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($server, false);
    fclose($server);

    expect(transportFailure("http://{$address}/"))->toBe(TransportFailure::NOT_SENT);
});

it('reports a server that never answers as timed out', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($server, false);

    expect(transportFailure("http://{$address}/", 0.3))->toBe(TransportFailure::TIMEOUT);

    fclose($server);
});
