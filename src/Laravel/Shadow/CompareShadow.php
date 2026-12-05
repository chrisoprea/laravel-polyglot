<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Shadow;

use Google\Protobuf\Internal\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Polyglot\Bridge\Core\Async\EnvelopeCodec;
use Polyglot\Bridge\Core\Bridge;
use Polyglot\Bridge\Core\Registry\Registry;
use Polyglot\Envelope\V1\ExecutionContext as ContextMessage;

class CompareShadow implements ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 1;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $operation,
        public string $implementation,
        public string $input,
        public string $output,
        public string $context,
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(Bridge $bridge, Registry $registry): void
    {
        $definition = $registry->definition($this->operation);

        $bridge->compare(
            $definition->id,
            $this->implementation,
            $this->message($definition->inputClass, $this->input),
            $this->message($definition->outputClass, $this->output),
            EnvelopeCodec::context($this->message(ContextMessage::class, $this->context)),
        );
    }

    /**
     * Get the display name for the queued job.
     */
    public function displayName(): string
    {
        return "polyglot:shadow:{$this->operation}";
    }

    /**
     * Decode a message of the given class.
     *
     * @template TMessage of \Google\Protobuf\Internal\Message
     *
     * @param  class-string<TMessage>  $class
     * @return TMessage
     */
    protected function message(string $class, string $encoded): Message
    {
        $message = new $class;

        $message->mergeFromString((string) base64_decode($encoded, true));

        return $message;
    }
}
