<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Core\Driver;

use Closure;
use Google\Protobuf\Internal\Message;
use Polyglot\Bridge\Core\Context\ExecutionContext;
use Polyglot\Bridge\Core\Contract\OperationDefinition;
use Polyglot\Bridge\Core\Error\ErrorCode;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Bridge\Core\Registry\Registry;
use Throwable;

class LocalDriver implements Driver
{
    /**
     * Create a new local driver instance.
     *
     * In strict mode, messages are serialized and parsed again on the way in
     * and out, so contract drift surfaces before any native implementation exists.
     *
     * @param  \Closure(class-string): object  $resolver
     */
    public function __construct(
        protected Registry $registry,
        protected Closure $resolver,
        protected bool $strict = false,
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function execute(OperationDefinition $operation, Message $input, ExecutionContext $context, array $endpoint): Message
    {
        $handler = $this->registry->handler($operation->id) ?? throw new PolyglotException(
            ErrorCode::Unimplemented, 'polyglot.no_implementation', "No PHP handler for [{$operation->id}].", operation: $operation->id->value,
        );

        try {
            $output = ($this->resolver)($handler['class'])->{$handler['method']}($this->prepare($input));
        } catch (PolyglotException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw $this->mapException($operation, $handler['errors'], $e);
        }

        return $this->prepare($output);
    }

    /**
     * Map a handler exception through its #[MapError] attributes.
     *
     * @param  list<array{exception: class-string<\Throwable>, code: int, reason: string, retryable: bool}>  $errors
     */
    protected function mapException(OperationDefinition $operation, array $errors, Throwable $e): Throwable
    {
        foreach ($errors as $error) {
            if ($e instanceof $error['exception']) {
                return new PolyglotException(
                    ErrorCode::from($error['code']), $error['reason'], $error['reason'] ?: $e->getMessage(), $error['retryable'], $operation->id->value, previous: $e,
                );
            }
        }

        return $e;
    }

    /**
     * Get the message to hand over, round-tripped through JSON in strict mode.
     *
     * @template TMessage of \Google\Protobuf\Internal\Message
     *
     * @param  TMessage  $message
     * @return TMessage
     */
    protected function prepare(Message $message): Message
    {
        if (! $this->strict) {
            return $message;
        }

        $copy = new ($message::class);

        $copy->mergeFromJsonString($message->serializeToJsonString());

        return $copy;
    }
}
