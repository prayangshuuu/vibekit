<?php

namespace App\Console\Commands;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ValidateOpenApiCommand extends Command
{
    protected $signature = 'openapi:validate {--output=storage/app/openapi/v1.json : Path to export the OpenAPI JSON}';

    protected $description = 'Generate and validate the v1 OpenAPI 3.1 contract';

    public function handle(Generator $generator): int
    {
        $config = Scramble::getGeneratorConfig('default');
        $spec = $generator($config);

        $json = json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $outputPath = base_path((string) $this->option('output'));
        File::ensureDirectoryExists(dirname($outputPath));
        File::put($outputPath, $json);

        /** @var array<string, mixed> $parsed */
        $parsed = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $errors = [];

        $version = $parsed['openapi'] ?? null;
        if (! is_string($version) || ! str_starts_with($version, '3.1.')) {
            $errors[] = 'OpenAPI version must be 3.1.x.';
        }

        $paths = $parsed['paths'] ?? [];
        if (! is_array($paths)) {
            $errors[] = 'OpenAPI paths must be an object.';
            $paths = [];
        }

        foreach (['/branding', '/me'] as $requiredPath) {
            if (! array_key_exists($requiredPath, $paths) && ! array_key_exists('/v1'.$requiredPath, $paths)) {
                $errors[] = "Missing required OpenAPI path: {$requiredPath}";
            }
        }

        $schemas = $parsed['components']['schemas'] ?? [];
        if (! is_array($schemas) || ! array_key_exists('ErrorResponse', $schemas)) {
            $errors[] = 'Missing required ErrorResponse schema in components.schemas.';
        }

        $securitySchemes = $parsed['components']['securitySchemes'] ?? [];
        if (! is_array($securitySchemes) || $securitySchemes === []) {
            $errors[] = 'Missing securitySchemes in components.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info('OpenAPI 3.1 contract validated ('.count($paths).' paths) -> '.$outputPath);

        return self::SUCCESS;
    }
}
