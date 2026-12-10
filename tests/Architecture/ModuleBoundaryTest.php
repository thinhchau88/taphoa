<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Guards the modular-monolith rules from docs/architecture.md §5:
 *  - a module may use another module only through its Contracts, DTOs, Enums and Events;
 *  - the shared kernel depends on no business module;
 *  - every module directory is listed in config/modules.php.
 *
 * The Report module is the documented exception: it may read other modules' models.
 */
class ModuleBoundaryTest extends TestCase
{
    private const PUBLIC_NAMESPACES = ['Contracts', 'DTOs', 'Enums', 'Events'];

    private const BASE = __DIR__.'/../../app';

    public function test_modules_use_each_other_only_through_public_namespaces(): void
    {
        $violations = [];

        foreach ($this->phpFiles(self::BASE.'/Modules') as $file) {
            $module = $this->moduleOf($file);

            if ($module === 'Report') {
                continue;
            }

            foreach ($this->importedModuleClasses($file) as [$otherModule, $namespace, $class]) {
                if ($otherModule !== $module && ! in_array($namespace, self::PUBLIC_NAMESPACES, true)) {
                    $violations[] = "{$this->relative($file)} uses {$class}";
                }
            }
        }

        $this->assertSame([], $violations, "Modules may only use other modules' Contracts, DTOs, Enums and Events.");
    }

    public function test_shared_kernel_does_not_depend_on_business_modules(): void
    {
        $violations = [];

        foreach ($this->phpFiles(self::BASE.'/Shared') as $file) {
            foreach ($this->importedModuleClasses($file) as [, , $class]) {
                $violations[] = "{$this->relative($file)} uses {$class}";
            }
        }

        $this->assertSame([], $violations, 'app/Shared must not reference App\\Modules.');
    }

    public function test_every_module_directory_is_registered(): void
    {
        /** @var array{enabled: list<string>} $config */
        $config = require __DIR__.'/../../config/modules.php';

        $directories = array_map('basename', glob(self::BASE.'/Modules/*', GLOB_ONLYDIR) ?: []);
        sort($directories);
        $registered = $config['enabled'];
        sort($registered);

        $this->assertSame($registered, $directories);
    }

    /**
     * @return list<SplFileInfo>
     */
    private function phpFiles(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * Every App\Modules\<Module>\<Namespace>\... reference in a file.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function importedModuleClasses(SplFileInfo $file): array
    {
        $source = (string) file_get_contents($file->getPathname());
        // Ignore the file's own namespace declaration.
        $source = (string) preg_replace('/^namespace\s+[^;]+;/m', '', $source);

        preg_match_all('/App\\\\Modules\\\\(\w+)\\\\(\w+)[\\\\\w]*/', $source, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m): array => [$m[1], $m[2], $m[0]], $matches);
    }

    private function moduleOf(SplFileInfo $file): string
    {
        $relative = str_replace('\\', '/', substr((string) $file->getRealPath(), strlen((string) realpath(self::BASE.'/Modules')) + 1));

        return explode('/', $relative)[0];
    }

    private function relative(SplFileInfo $file): string
    {
        return str_replace('\\', '/', substr((string) $file->getRealPath(), strlen((string) realpath(self::BASE)) + 1));
    }
}
