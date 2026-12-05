<?php

declare(strict_types=1);

namespace Polyglot\Bridge\Laravel\Console;

use Illuminate\Console\Command;
use Polyglot\Bridge\Laravel\PolyglotServiceProvider;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'polyglot:cache')]
class CacheCommand extends Command
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'polyglot:cache';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a cache file for faster operation registration';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $registry = PolyglotServiceProvider::buildRegistry($this->laravel)->toArray();

        file_put_contents(
            PolyglotServiceProvider::cachePath($this->laravel),
            '<?php return '.var_export($registry, true).';'.PHP_EOL,
        );

        $this->components->info('Operations cached successfully.');
    }
}
