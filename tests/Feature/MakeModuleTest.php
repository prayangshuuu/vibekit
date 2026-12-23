<?php

namespace Tests\Feature;

use App\Support\ModuleGenerator;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Generates into a copy of the files it connects to. CI also generates a module in the real project and runs its tests.
 */
class MakeModuleTest extends TestCase
{
    private const CONNECTED = [
        'routes/api.php',
        'routes/web.php',
        'app/Services/PrivacyService.php',
        'resources/js/lib/routes.ts',
        'resources/js/lib/navigation.ts',
    ];

    private Filesystem $files;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files = new Filesystem;
        $this->root = sys_get_temp_dir().'/vibekit-module-'.bin2hex(random_bytes(6));
        $this->files->copyDirectory(base_path('stubs/module'), "{$this->root}/stubs/module");
        foreach (self::CONNECTED as $file) {
            $this->files->ensureDirectoryExists(dirname("{$this->root}/{$file}"));
            $this->files->copy(base_path($file), "{$this->root}/{$file}");
        }
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_it_creates_and_connects_every_part(): void
    {
        $changed = $this->generate('gizmo samples');

        $this->assertContains('app/Models/GizmoSample.php', $changed);
        $this->assertContains('resources/js/pages/gizmo-samples/index.tsx', $changed);
        foreach ($changed as $file) {
            $this->assertStringNotContainsString('{{ ', $this->read($file), $file);
        }

        $this->assertStringContainsString("Route::patch('/gizmo-samples/{gizmoSample}', [GizmoSampleController::class, 'update'])", $this->read('routes/api.php'));
        $this->assertStringContainsString("Inertia::render('gizmo-samples/index')", $this->read('routes/web.php'));
        $this->assertStringContainsString("GizmoSample::query()->where('user_id', \$user->id)->delete();", $this->read('app/Services/PrivacyService.php'));
        $this->assertStringContainsString("'gizmo-samples.index': '/gizmo-samples',", $this->read('resources/js/lib/routes.ts'));
        $this->assertStringContainsString("title: 'Gizmo samples'", $this->read('resources/js/lib/navigation.ts'));
    }

    public function test_a_second_module_does_not_import_twice(): void
    {
        $this->generate('gizmo sample');
        $this->generate('gizmo spare');

        $this->assertSame(1, preg_match_all('/import \{[^}]*\bFolder\b[^}]*\}/', $this->read('resources/js/lib/navigation.ts')));
        $this->assertSame(1, substr_count($this->read('routes/api.php'), 'use App\Http\Controllers\Api\V1\GizmoSpareController;'));
    }

    #[DataProvider('refusedNames')]
    public function test_it_refuses_unusable_names_without_changing_anything(string $name): void
    {
        $this->files->ensureDirectoryExists("{$this->root}/app/Models");
        $this->files->put("{$this->root}/app/Models/Existing.php", '<?php');
        $before = $this->snapshot();

        try {
            $this->generate($name);
            $this->fail("\"{$name}\" was accepted.");
        } catch (RuntimeException) {
            $this->assertSame($before, $this->snapshot());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedNames(): array
    {
        return [
            'empty' => [''],
            'starts with a digit' => ['3d model'],
            'path' => ['../Project'],
            'reserved word' => ['Class'],
            'existing model' => ['Existing'],
            'existing route' => ['Ticket'],
        ];
    }

    /**
     * @return list<string>
     */
    private function generate(string $name): array
    {
        return (new ModuleGenerator($this->root, $this->files))->generate($name);
    }

    private function read(string $file): string
    {
        return $this->files->get("{$this->root}/{$file}");
    }

    /**
     * @return array<string, string>
     */
    private function snapshot(): array
    {
        $contents = [];
        foreach ($this->files->allFiles($this->root) as $file) {
            $contents[$file->getRelativePathname()] = $file->getContents();
        }
        ksort($contents);

        return $contents;
    }
}
