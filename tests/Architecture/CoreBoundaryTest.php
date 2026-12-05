<?php

declare(strict_types=1);

arch('core is framework independent')
    ->expect('Polyglot\Bridge\Core')
    ->not->toUse(['Illuminate', 'Laravel', 'Orchestra', 'Polyglot\Bridge\Laravel', 'Polyglot\Bridge\Attributes\Operation']);

arch('core does not use framework helpers')
    ->expect('Polyglot\Bridge\Core')
    ->not->toUse(['app', 'config', 'request', 'auth', 'session', 'env', 'now']);

arch('core uses strict types')
    ->expect('Polyglot\Bridge\Core')
    ->toUseStrictTypes();

arch('no debugging leftovers')
    ->expect('Polyglot\Bridge')
    ->not->toUse(['dd', 'dump', 'var_dump', 'ray']);
