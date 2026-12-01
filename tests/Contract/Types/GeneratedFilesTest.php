<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Types;

use Sloyka\Types\ContractGenerator;
use Sloyka\Types\Generation\GeneratedFiles;
use PHPUnit\Framework\TestCase;

final class GeneratedFilesTest extends TestCase
{
    private const array FILES = [
        'contracts' => ContractGenerator::HEADER . "export type Task = string;\n",
        'pages' => ContractGenerator::HEADER . "export {};\n",
        'routes' => ContractGenerator::HEADER . "export {};\n",
    ];

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/framework-generated-' . bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($this->root . '/src', 0700, true));
        $this->root = realpath($this->root) ?: throw new \LogicException('Cannot resolve fixture root.');
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->root);
    }

    public function testCheckIsNonMutatingAndGenerationIsDeterministic(): void
    {
        $writer = new GeneratedFiles();
        $directory = $this->root . '/src/generated';
        try {
            $writer->synchronize($this->root, self::FILES, true);
            $this->fail('Missing files accepted.');
        } catch (\LogicException $error) {
            $this->assertStringContainsString('Missing or stale', $error->getMessage());
        }
        $this->assertDirectoryDoesNotExist($directory);
        $writer->synchronize($this->root, self::FILES);
        $writer->synchronize($this->root, self::FILES, true);
        $changed = self::FILES;
        $changed['contracts'] .= '// changed';
        try {
            $writer->synchronize($this->root, $changed, true);
            $this->fail('Stale files accepted.');
        } catch (\LogicException $error) {
            $this->assertStringContainsString('contracts.ts', $error->getMessage());
        }
        $this->assertSame(self::FILES['contracts'], file_get_contents($directory . '/contracts.ts'));
        $writer->synchronize($this->root, $changed);
        $writer->synchronize($this->root, $changed, true);
        $this->assertSame($changed['contracts'], file_get_contents($directory . '/contracts.ts'));
    }

    public function testRefusesUnownedContentAndLinkedFiles(): void
    {
        $writer = new GeneratedFiles();
        $directory = $this->root . '/src/generated';
        $writer->synchronize($this->root, self::FILES);
        $outside = $this->root . '/outside';
        file_put_contents($outside, 'untouched');
        foreach (['extra', 'unowned', 'symlink', 'hardlink'] as $mode) {
            $path = $directory . '/routes.ts';
            if ($mode === 'extra') {
                $path = $directory . '/extra.ts';
                file_put_contents($path, 'unrelated');
            } else {
                unlink($path);
                match ($mode) {
                    'unowned' => file_put_contents($path, 'manual file'),
                    'symlink' => symlink($outside, $path),
                    'hardlink' => link($outside, $path),
                };
            }
            foreach ([true, false] as $check) {
                try {
                    $writer->synchronize($this->root, self::FILES, $check);
                    $this->fail('Unsafe output accepted: ' . $mode);
                } catch (\LogicException $error) {
                    $this->assertNotSame('', $error->getMessage());
                }
            }
            $this->assertSame('untouched', file_get_contents($outside));
            $this->assertSame(self::FILES['contracts'], file_get_contents($directory . '/contracts.ts'));
            unlink($path);
            $writer->synchronize($this->root, self::FILES);
        }
    }

    public function testRefusesAlternativeLinkedProjectRoots(): void
    {
        $real = $this->root . '/real';
        $this->assertTrue(mkdir($real . '/src', 0700, true));
        $alias = $this->root . '/alias';
        $this->assertTrue(symlink($real, $alias));
        $writer = new GeneratedFiles();
        foreach ([$alias, $alias . '/', $alias . '/.', $alias . '/src/..'] as $path) {
            foreach ([true, false] as $check) {
                try {
                    $writer->synchronize($path, self::FILES, $check);
                    $this->fail('Unsafe project root accepted: ' . $path);
                } catch (\LogicException $error) {
                    $this->assertSame('Invalid project root.', $error->getMessage());
                }
            }
        }
        $this->assertDirectoryDoesNotExist($real . '/src/generated');
    }

    public function testRefusesLinkedDirectory(): void
    {
        $outside = $this->root . '/outside';
        mkdir($outside);
        symlink($outside, $this->root . '/src/generated');
        $this->expectExceptionMessage('Unsafe generated directory');
        new GeneratedFiles()->synchronize($this->root, self::FILES);
    }

    public function testExplicitResourcesDirectoryDoesNotAffectLegacyOutput(): void
    {
        $writer = new GeneratedFiles();
        $target = 'resources/js/generated';
        $this->assertTrue(mkdir($this->root . '/resources/js', 0700, true));
        try {
            $writer->synchronize($this->root, self::FILES, true, $target);
            $this->fail('Missing files accepted.');
        } catch (\LogicException $error) {
            $this->assertStringContainsString('Missing or stale', $error->getMessage());
        }
        $this->assertDirectoryDoesNotExist($this->root . '/' . $target);
        $writer->synchronize($this->root, self::FILES, relativeDirectory: $target);
        $writer->synchronize($this->root, self::FILES, true, $target);
        $this->assertDirectoryDoesNotExist($this->root . '/src/generated');
        $writer->synchronize($this->root, self::FILES);
        $changed = self::FILES;
        $changed['routes'] .= "/* update */\n";
        $writer->synchronize($this->root, $changed, relativeDirectory: $target);
        $this->assertSame($changed['routes'], file_get_contents($this->root . '/' . $target . '/routes.ts'));
        $this->assertSame(self::FILES['routes'], file_get_contents($this->root . '/src/generated/routes.ts'));
    }

    public function testRejectsUnsafeExplicitDirectoryBeforeWriting(): void
    {
        $writer = new GeneratedFiles();
        $this->assertTrue(mkdir($this->root . '/resources'));
        $this->assertTrue(symlink($this->root . '/src', $this->root . '/resources/js'));
        foreach ([
            '/tmp/generated', '../generated', 'src/../generated', 'src//generated',
            'src/./generated', 'src\generated', 'src/generated/', '',
            'missing/js/generated', 'resources/js/generated',
        ] as $target) {
            foreach ([true, false] as $check) {
                try {
                    $writer->synchronize($this->root, self::FILES, $check, $target);
                    $this->fail('Unsafe directory accepted: ' . $target);
                } catch (\LogicException $error) {
                    $this->assertNotSame('', $error->getMessage());
                }
            }
        }
        $this->assertDirectoryDoesNotExist($this->root . '/missing');
        $this->assertDirectoryDoesNotExist($this->root . '/src/generated');
    }

    public function testInvalidExplicitTargetDoesNotPartiallyUpdateFiles(): void
    {
        $writer = new GeneratedFiles();
        $this->assertTrue(mkdir($this->root . '/resources/js', 0700, true));
        $target = 'resources/js/generated';
        $writer->synchronize($this->root, self::FILES, relativeDirectory: $target);
        $directory = $this->root . '/' . $target;
        $changed = self::FILES;
        $changed['contracts'] .= "/* update */\n";
        $changed['routes'] = 'not owned';
        try {
            $writer->synchronize($this->root, $changed, relativeDirectory: $target);
            $this->fail('Invalid input accepted.');
        } catch (\LogicException $error) {
            $this->assertStringContainsString('Invalid generated content', $error->getMessage());
        }
        $this->assertSame(self::FILES['contracts'], file_get_contents($directory . '/contracts.ts'));
        $changed['routes'] = self::FILES['routes'];
        $outside = $this->root . '/unowned';
        file_put_contents($outside, self::FILES['routes']);
        unlink($directory . '/routes.ts');
        $this->assertTrue(link($outside, $directory . '/routes.ts'));
        foreach ([true, false] as $check) {
            try {
                $writer->synchronize($this->root, $changed, $check, $target);
                $this->fail('Hardlinked output accepted.');
            } catch (\LogicException $error) {
                $this->assertStringContainsString('Unsafe linked generated file', $error->getMessage());
            }
        }
        $this->assertSame(self::FILES['contracts'], file_get_contents($directory . '/contracts.ts'));
        $this->assertSame(self::FILES['routes'], file_get_contents($outside));
    }
}
