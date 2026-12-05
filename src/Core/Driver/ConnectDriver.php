<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Driver;

use Google\Protobuf\Internal\Message;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Driver\Http\HttpTransport;
use Polyglot\Bridge\Core\Driver\Http\TransportFailure;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Errors\V1\Error as ErrorDetail;

class ConnectDriver implements Driver
{
    /**
     * The Connect error detail type carrying the normalized error.
     */
    protected const ERROR_DETAIL = 'polyglot.errors.v1.Error';

    /**
     * Create a new Connect driver instance.
     */
    public function __construct(
        protected HttpTransport $transport,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function execute(OperationDefinition $operation, Message $input, ExecutionContext $context, array $endpoint): Message
    {
        $body = $input->serializeToJsonString();

        if ($operation->maxRequestBytes > 0 && strlen($body) > $operation->maxRequestBytes) {
            throw new PolyglotException(ErrorCode::InvalidArgument, 'polyglot.request_too_large', "The request exceeds {$operation->maxRequestBytes} bytes.", operation: $operation->id->value);
        }

        $remaining = $context->remainingMilliseconds();

        try {
            $response = $this->transport->post(
                rtrim((string) $endpoint['url'], '/').$operation->procedure,
                $this->headers($context, $endpoint, $remaining),
                $body,
                $remaining !== null ? $remaining / 1000 : (float) ($endpoint['timeout'] ?? 30),
            );
        } catch (TransportFailure $e) {
            throw $this->transportError($operation, $e);
        }

        if ($response['status'] !== 200) {
            throw $this->responseError($operation, $response['status'], $response['body']);
        }

        $output = new ($operation->outputClass);

        $output->mergeFromJsonString($response['body'], true);

        return $output;
    }

    /**
     * Get the request headers for the call.
     *
     * @param  array<string, mixed>  $endpoint
     * @return array<string, string>
     */
    protected function headers(ExecutionContext $context, array $endpoint, ?int $remaining): array
    {
        return array_filter([
            'Content-Type' => 'application/json',
            'Connect-Protocol-Version' => '1',
            'Connect-Timeout-Ms' => $remaining !== null ? (string) max(1, $remaining) : null,
            'Authorization' => isset($endpoint['token']) ? 'Bearer '.$endpoint['token'] : null,
            'traceparent' => $context->traceparent,
            'X-Correlation-Id' => $context->correlationId,
            'X-Causation-Id' => $context->causationId,
            'X-Tenant-Id' => $context->tenantId,
            'X-Caller-Service' => $context->callerService,
            'X-Actor-Token' => $context->actorToken(),
            'Idempotency-Key' => $context->idempotencyKey,
            'Accept-Language' => $context->locale,
            'X-Timezone' => $context->timezone,
        ], fn (?string $value) => $value !== null && $value !== '');
    }

    /**
     * Create the exception for a failed transport.
     *
     * Only a request that never left the client is reported as unavailable,
     * since anything else may already have run.
     */
    protected function transportError(OperationDefinition $operation, TransportFailure $e): PolyglotException
    {
        $code = match ($e->kind) {
            TransportFailure::NOT_SENT => ErrorCode::Unavailable,
            TransportFailure::TIMEOUT => ErrorCode::DeadlineExceeded,
            default => ErrorCode::Unknown,
        };

        return new PolyglotException($code, 'polyglot.transport', $e->getMessage(), operation: $operation->id->value, previous: $e);
    }

    /**
     * Create the exception for an error response.
     */
    protected function responseError(OperationDefinition $operation, int $status, string $body): PolyglotException
    {
        $error = json_decode($body, true);

        if (! is_array($error) || ! isset($error['code'])) {
            return new PolyglotException(ErrorCode::fromHttpStatus($status), 'polyglot.http_status', "HTTP {$status}", operation: $operation->id->value);
        }

        $code = ErrorCode::fromConnectName((string) $error['code']);
        $message = (string) ($error['message'] ?? '');

        foreach ($error['details'] ?? [] as $detail) {
            if (($detail['type'] ?? null) !== static::ERROR_DETAIL) {
                continue;
            }

            $normalized = new ErrorDetail;

            $normalized->mergeFromString(static::decodeBase64((string) $detail['value']));

            return new PolyglotException(
                $code,
                $normalized->getReason(),
                $message,
                $normalized->getRetryable(),
                $operation->id->value,
                iterator_to_array($normalized->getDetails()),
            );
        }

        return new PolyglotException($code, '', $message, operation: $operation->id->value);
    }

    /**
     * Decode base64 in either alphabet, with or without padding.
     */
    protected static function decodeBase64(string $value): string
    {
        $value = strtr($value, '-_', '+/');

        return (string) base64_decode($value.str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    }
}
