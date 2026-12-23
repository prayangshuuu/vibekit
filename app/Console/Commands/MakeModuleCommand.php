<?php

namespace App\Console\Commands;

use App\Support\ModuleGenerator;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class MakeModuleCommand extends Command
{
    protected $signature = 'make:module {name : What the module manages, such as Project}';

    protected $description = 'Create a working feature: migration, model, policy, service, v1 API, page, navigation and tests';

    public function handle(Filesystem $files): int
    {
        try {
            $changed = (new ModuleGenerator(base_path(), $files))->generate((string) $this->argument('name'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->bulletList($changed);
        $this->format($changed);

        $this->line('Next:');
        $this->components->bulletList([
            'Change the example fields (name, description) in the migration, model, factory, requests, resource, page and tests.',
            'Add the data to generateExport() in app/Services/PrivacyService.php if it is personal. Account deletion is already covered.',
            'php artisan migrate',
            'npm run api:types',
            './bin/check',
        ]);

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $changed
     */
    private function format(array $changed): void
    {
        $php = array_values(array_filter($changed, static fn (string $file): bool => str_ends_with($file, '.php')));
        $typescript = array_values(array_diff($changed, $php));

        foreach ([[PHP_BINARY, 'vendor/bin/pint', ...$php], ['npx', '--no-install', 'prettier', '--write', ...$typescript]] as $command) {
            if (Process::path(base_path())->run($command)->failed()) {
                $this->warn('Could not format the new files. Run: ./bin/check --fix');
            }
        }
    }
}
