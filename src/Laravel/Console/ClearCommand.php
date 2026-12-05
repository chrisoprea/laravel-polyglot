<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Console;

use Illuminate\Console\Command;
use Polyglot\Bridge\Laravel\PolyglotServiceProvider;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'polyglot:clear')]
class ClearCommand extends Command
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'polyglot:clear';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove the operation cache file';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $path = PolyglotServiceProvider::cachePath($this->laravel);

        if (is_file($path)) {
            unlink($path);
        }

        $this->components->info('Operation cache cleared successfully.');
    }
}
