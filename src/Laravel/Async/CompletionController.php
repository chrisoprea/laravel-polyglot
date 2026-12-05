<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Async;

use Google\Protobuf\Internal\GPBDecodeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Polyglot\Bridge\Core\Error\PolyglotException;
use Polyglot\Envelope\V1\Completion;

class CompletionController
{
    /**
     * Record a completion reported by a worker.
     *
     * A successful response tells the worker the completion is safe; any
     * other response makes it retry the job.
     */
    public function __invoke(Request $request, Completions $completions): JsonResponse
    {
        if (! $this->authorized($request)) {
            return new JsonResponse(['code' => 'unauthenticated'], 401);
        }

        try {
            $completion = $this->completion($request);

            $first = $completions->receive($completion);
        } catch (PolyglotException $e) {
            return new JsonResponse(['code' => $e->errorCode->connectName(), 'reason' => $e->reason, 'message' => $e->getMessage()], 400);
        } catch (GPBDecodeException $e) {
            return new JsonResponse(['code' => 'invalid_argument', 'reason' => 'polyglot.completion_malformed', 'message' => $e->getMessage()], 400);
        }

        return new JsonResponse(['id' => $completion->getRequestId(), 'duplicate' => ! $first], $first ? 202 : 200);
    }

    /**
     * Determine if the request carries the completion token.
     */
    protected function authorized(Request $request): bool
    {
        $token = (string) config('polyglot.completions.token');

        return $token !== '' && hash_equals($token, (string) $request->bearerToken());
    }

    /**
     * Decode the completion from a binary or JSON request body.
     *
     * @throws \Google\Protobuf\Internal\GPBDecodeException
     */
    protected function completion(Request $request): Completion
    {
        $completion = new Completion;

        if ($request->isJson()) {
            $completion->mergeFromJsonString($request->getContent(), true);
        } else {
            $completion->mergeFromString($request->getContent());
        }

        return $completion;
    }
}
