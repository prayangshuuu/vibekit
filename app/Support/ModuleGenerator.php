<?php

namespace App\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Creates a working feature from stubs/module and connects it to the routes, navigation and account deletion.
 * Everything is prepared before anything is written, so a refused name leaves the project untouched.
 */
final class ModuleGenerator
{
    /** Lines containing this comment mark where generated code is inserted. */
    private const MARKER = '// make:module';

    private const RESERVED = [
        'abstract', 'array', 'bool', 'case', 'class', 'const', 'default', 'echo', 'enum', 'false', 'final', 'float', 'function', 'int',
        'interface', 'iterable', 'list', 'mixed', 'namespace', 'never', 'null', 'object', 'parent', 'readonly', 'self', 'static', 'string',
        'switch', 'trait', 'true', 'void', 'controller', 'factory', 'model', 'record', 'request', 'response', 'resource', 'service',
    ];

    public function __construct(private readonly string $root, private readonly Filesystem $files) {}

    /**
     * @return list<string> The created and changed files, relative to the project
     */
    public function generate(string $name): array
    {
        $model = Str::studly(Str::singular(trim($name)));
        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $model) !== 1 || in_array(strtolower($model), self::RESERVED, true)) {
            throw new RuntimeException("\"{$name}\" cannot be used as a name. Try a noun, such as Project.");
        }

        $label = Str::lower(Str::headline($model));
        $path = Str::plural(Str::kebab($model));
        $values = [
            'Model' => $model,
            'model' => Str::camel($model),
            'snake' => Str::snake($model),
            'table' => Str::plural(Str::snake($model)),
            'path' => $path,
            'label' => $label,
            'labels' => Str::plural($label),
            'Label' => Str::ucfirst($label),
            'Labels' => Str::ucfirst(Str::plural($label)),
        ];

        $this->ensureFree($values);

        $contents = [];
        foreach ($this->targets($values) as $stub => $target) {
            $contents[$target] = $this->render($this->read("stubs/module/{$stub}.stub"), $values);
        }
        foreach ($this->connections($values) as $target => [$import, $lines]) {
            $contents[$target] = $this->connect($target, $import, $lines);
        }

        foreach ($contents as $target => $content) {
            $this->files->ensureDirectoryExists(dirname("{$this->root}/{$target}"));
            $this->files->put("{$this->root}/{$target}", $content);
        }

        return array_keys($contents);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function targets(array $values): array
    {
        $model = $values['Model'];

        return [
            'migration' => 'database/migrations/'.now()->format('Y_m_d_His')."_create_{$values['table']}_table.php",
            'model' => "app/Models/{$model}.php",
            'factory' => "database/factories/{$model}Factory.php",
            'policy' => "app/Policies/{$model}Policy.php",
            'service' => "app/Services/{$model}Service.php",
            'store-request' => "app/Http/Requests/Api/V1/Store{$model}Request.php",
            'update-request' => "app/Http/Requests/Api/V1/Update{$model}Request.php",
            'resource' => "app/Http/Resources/Api/V1/{$model}Resource.php",
            'controller' => "app/Http/Controllers/Api/V1/{$model}Controller.php",
            'test' => "tests/Feature/{$model}Test.php",
            'page' => "resources/js/pages/{$values['path']}/index.tsx",
            'page-test' => "resources/js/__tests__/{$values['path']}.test.tsx",
        ];
    }

    /**
     * The import and the lines to add to each existing file.
     *
     * @param  array<string, string>  $values
     * @return array<string, array{?string, list<string>}>
     */
    private function connections(array $values): array
    {
        ['Model' => $model, 'model' => $parameter, 'path' => $path, 'Labels' => $title] = $values;
        $route = static fn (string $verb, string $uri, string $action): string => "Route::{$verb}('/{$path}{$uri}', [{$model}Controller::class, '{$action}'])->name('api.v1.{$path}.{$action}');";

        return [
            'routes/api.php' => ["use App\\Http\\Controllers\\Api\\V1\\{$model}Controller;", [
                $route('get', '', 'index'),
                $route('post', '', 'store'),
                $route('get', "/{{$parameter}}", 'show'),
                $route('patch', "/{{$parameter}}", 'update'),
                $route('delete', "/{{$parameter}}", 'destroy'),
            ]],
            'routes/web.php' => [null, ["Route::get('/{$path}', fn () => Inertia::render('{$path}/index'))->name('{$path}.index');"]],
            'app/Services/PrivacyService.php' => ["use App\\Models\\{$model};", ["{$model}::query()->where('user_id', \$user->id)->delete();"]],
            'resources/js/lib/routes.ts' => [null, ["'{$path}.index': '/{$path}',"]],
            'resources/js/lib/navigation.ts' => ["import { Folder } from 'lucide-react';", ["{ title: '{$title}', url: appRoute('{$path}.index'), icon: Folder },"]],
        ];
    }

    /**
     * @param  array<string, string>  $values
     */
    private function ensureFree(array $values): void
    {
        foreach ($this->targets($values) as $target) {
            if ($this->files->exists("{$this->root}/{$target}")) {
                throw new RuntimeException("{$target} already exists.");
            }
        }

        if ($this->files->glob("{$this->root}/database/migrations/*_create_{$values['table']}_table.php") !== []) {
            throw new RuntimeException("A migration for the {$values['table']} table already exists.");
        }

        foreach (['routes/api.php', 'routes/web.php'] as $routes) {
            if (preg_match("#'/".preg_quote($values['path'], '#')."['/]#", $this->read($routes)) === 1) {
                throw new RuntimeException("/{$values['path']} is already used in {$routes}.");
            }
        }
    }

    /**
     * @param  list<string>  $lines
     */
    private function connect(string $target, ?string $import, array $lines): string
    {
        $content = $this->read($target);
        if (preg_match('#^([ \t]*)'.preg_quote(self::MARKER, '#').'.*$#m', $content, $match, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException("{$target} has no \"".self::MARKER.'" comment to show where to add code.');
        }

        $indent = $match[1][0];
        $block = implode('', array_map(static fn (string $line): string => "{$indent}{$line}\n", $lines));
        $content = substr_replace($content, $block, $match[0][1], 0);

        if ($import === null || $this->isImported($content, $import)) {
            return $content;
        }

        // Before the first import. The formatters then sort and merge them.
        return (string) preg_replace_callback('/^(?:use|import) /m', static fn (array $found): string => "{$import}\n{$found[0]}", $content, 1);
    }

    private function isImported(string $content, string $import): bool
    {
        return preg_match('/import \{ (\w+) \} from \'([^\']+)\'/', $import, $parts) === 1
            ? preg_match("/import \{[^}]*\b{$parts[1]}\b[^}]*\} from '".preg_quote($parts[2], '/')."'/", $content) === 1
            : str_contains($content, $import);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function render(string $stub, array $values): string
    {
        $placeholders = array_map(static fn (string $key): string => "{{ {$key} }}", array_keys($values));

        return str_replace($placeholders, array_values($values), $stub);
    }

    private function read(string $path): string
    {
        return $this->files->get("{$this->root}/{$path}");
    }
}
