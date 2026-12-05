<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Tests\Fixtures;

use Illuminate\Http\Request;
use Polyglot\Bridge\Core\Context\ExecutionContext;

class ContextFromHeaders
{
    public function __invoke(ExecutionContext $context, ?Request $request): ExecutionContext
    {
        return $context
            ->withTenant($request?->header('X-Tenant'))
            ->withActorToken($request?->header('X-Actor-Token'));
    }
}
