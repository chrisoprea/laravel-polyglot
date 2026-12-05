<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Driver\Http;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\RequestOptions;

class GuzzleTransport implements HttpTransport
{
    /**
     * The cURL errors raised before the request left the client.
     *
     * @var list<int>
     */
    protected const NOT_SENT_ERRORS = [
        5, // CURLE_COULDNT_RESOLVE_PROXY
        6, // CURLE_COULDNT_RESOLVE_HOST
        7, // CURLE_COULDNT_CONNECT
    ];

    /**
     * The cURL error raised when the operation timed out.
     */
    protected const TIMEOUT_ERROR = 28;

    /**
     * Create a new Guzzle transport instance.
     */
    public function __construct(
        protected ClientInterface $client = new Client,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function post(string $url, array $headers, string $body, float $timeout): array
    {
        try {
            $response = $this->client->request('POST', $url, [
                RequestOptions::HEADERS => $headers,
                RequestOptions::BODY => $body,
                RequestOptions::TIMEOUT => $timeout,
                RequestOptions::CONNECT_TIMEOUT => min($timeout, 1.0),
                RequestOptions::HTTP_ERRORS => false,
            ]);
        } catch (TransferException $e) {
            throw new TransportFailure($this->failureKind($e), $e->getMessage(), $e);
        }

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody()];
    }

    /**
     * Determine how far the failed request got.
     *
     * Guzzle 7 reports the cURL error number in the handler context, while
     * Guzzle 8 reports it through the class of the exception.
     */
    protected function failureKind(TransferException $e): string
    {
        if (method_exists($e, 'getHandlerContext')) {
            $error = $e->getHandlerContext()['errno'] ?? null;

            return match (true) {
                $error === static::TIMEOUT_ERROR => TransportFailure::TIMEOUT,
                $e instanceof ConnectException && in_array($error, static::NOT_SENT_ERRORS, true) => TransportFailure::NOT_SENT,
                default => TransportFailure::UNKNOWN,
            };
        }

        return match (true) {
            $e instanceof ConnectTimeoutException,
            $e instanceof NetworkTimeoutException,
            $e instanceof ResponseTimeoutException => TransportFailure::TIMEOUT,
            $e instanceof ConnectException => TransportFailure::NOT_SENT,
            default => TransportFailure::UNKNOWN,
        };
    }
}
