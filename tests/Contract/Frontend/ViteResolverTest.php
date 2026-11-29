<?php

declare(strict_types=1);

namespace Framework\Tests\Contract\Frontend;

use Framework\Frontend\ViteConfig;
use Framework\Frontend\ViteResolver;
use LogicException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class ViteResolverTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/framework-vite-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/.vite', 0700, true);
        mkdir($this->root . '/assets');
        foreach (['app.js', 'shared.js', 'dynamic.js', 'entry.css', 'shared.css', 'dynamic.css'] as $name) {
            file_put_contents($this->root . '/assets/' . $name, 'fixture');
        }
    }

    protected function tearDown(): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo) {
                throw new RuntimeException('Unexpected fixture path.');
            }
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->root);
    }

    /** @return array<string, array<string, mixed>> */
    private function graph(): array
    {
        return [
            'src/app.ts' => ['isEntry' => true, 'file' => 'assets/app.js', 'css' => ['assets/entry.css', 'assets/shared.css'], 'imports' => ['shared'], 'dynamicImports' => ['dynamic']],
            'shared' => ['file' => 'assets/shared.js', 'css' => ['assets/shared.css']],
            'dynamic' => ['file' => 'assets/dynamic.js', 'css' => ['assets/dynamic.css']],
        ];
    }

    /** @param array<string, array<string, mixed>> $graph */
    private function manifest(array $graph): void
    {
        file_put_contents($this->root . '/.vite/manifest.json', json_encode($graph, JSON_THROW_ON_ERROR));
    }

    public function testStaticCssOrderAndVersion(): void
    {
        $this->manifest($this->graph());
        $resolver = new ViteResolver(new ViteConfig($this->root));
        $assets = $resolver->resolve();
        self::assertSame(['/build/assets/entry.css', '/build/assets/shared.css'], $assets->styles);
        self::assertSame(['/build/assets/app.js'], $assets->scripts);
        self::assertSame($assets->version, $resolver->resolve()->version);
        $graph = $this->graph();
        $graph['src/app.ts']['css'] = ['assets/entry.css'];
        $this->manifest($graph);
        self::assertNotSame($assets->version, $resolver->resolve()->version);
    }

    public function testRejectsUnsafeManifestGraphs(): void
    {
        $resolver = new ViteResolver(new ViteConfig($this->root));
        foreach (['../outside.js', '/absolute.js', 'https://other.test/x.js', 'assets/%2e%2e/x.js', 'assets/x".js', 'assets/missing.js'] as $file) {
            $graph = $this->graph();
            $graph['dynamic']['file'] = $file;
            $this->manifest($graph);
            $this->assertRejected($resolver);
        }
        $graph = $this->graph();
        $graph['shared']['imports'] = ['src/app.ts'];
        $this->manifest($graph);
        $this->assertRejected($resolver);
        $graph = $this->graph();
        $graph['src/app.ts']['isEntry'] = false;
        $this->manifest($graph);
        $this->assertRejected($resolver);
        $graph = $this->graph();
        $graph['src/app.ts']['dynamicImports'] = ['missing'];
        $this->manifest($graph);
        $this->assertRejected($resolver);
    }

    private function assertRejected(ViteResolver $resolver): void
    {
        try {
            $resolver->resolve();
            self::fail('Unsafe Vite configuration accepted.');
        } catch (LogicException $error) {
            self::assertNotSame('', $error->getMessage());
        }
    }

    public function testMalformedManifestAndSymlinkEscape(): void
    {
        $resolver = new ViteResolver(new ViteConfig($this->root));
        foreach ([null, new \stdClass(), 'assets/entry.css', [7]] as $invalid) {
            $graph = $this->graph();
            $graph['src/app.ts']['css'] = $invalid;
            $this->manifest($graph);
            $this->assertRejected($resolver);
        }
        $graph = $this->graph();
        $graph['src/app.ts']['imports'] = null;
        $this->manifest($graph);
        $this->assertRejected($resolver);
        $outside = tempnam(sys_get_temp_dir(), 'vite-outside-');
        if ($outside === false) {
            throw new RuntimeException('Cannot create external fixture.');
        }
        try {
            symlink($outside, $this->root . '/assets/escape.js');
            $graph = $this->graph();
            $graph['dynamic']['file'] = 'assets/escape.js';
            $this->manifest($graph);
            $this->assertRejected($resolver);
        } finally {
            unlink($outside);
        }
    }

    public function testInvalidDevOriginRejected(): void
    {
        foreach (['https://example.test:5173', 'http://localhost:65536', 'http://localhost:5173/path', 'http://localhost:5173@evil.test', 'http://127.0.0.1:5173?x=1'] as $origin) {
            $this->assertRejected(new ViteResolver(new ViteConfig($this->root, devOrigin: $origin)));
        }
    }
}
