<?php

declare(strict_types=1);

namespace Sloyka\Frontend;

final readonly class ViteResolver
{
    public function __construct(private ViteConfig $config)
    {
    }

    public function resolve(): ViteAssets
    {
        $entry = self::path($this->config->entry);
        if ($this->config->devOrigin !== null) {
            $origin = $this->config->devOrigin;
            if (
                preg_match('~^http://(?:localhost|127\.0\.0\.1|\[::1\]):([1-9][0-9]{0,4})$~D', $origin, $match) !== 1
                || (int) $match[1] > 65535
            ) {
                throw new \LogicException('Invalid Vite dev origin.');
            }
            return new ViteAssets('dev', [], [$origin . '/build/@vite/client', $origin . '/build/' . $entry]);
        }

        $root = realpath($this->config->buildRoot);
        $manifest = $root === false ? false : realpath($root . '/.vite/manifest.json');
        if (
            $root === false
            || $manifest === false
            || !str_starts_with($manifest, $root . DIRECTORY_SEPARATOR)
            || !is_file($manifest)
            || !is_readable($manifest)
        ) {
            throw new \LogicException('Missing build manifest.');
        }
        $json = file_get_contents($manifest);
        if ($json === false) {
            throw new \LogicException('Unreadable build manifest.');
        }
        $decoded = json_decode($json, flags: JSON_THROW_ON_ERROR);
        if (!$decoded instanceof \stdClass) {
            throw new \LogicException('Invalid manifest object.');
        }
        $graph = get_object_vars($decoded);
        $entryChunk = $graph[$entry] ?? null;
        if (!$entryChunk instanceof \stdClass || ($entryChunk->isEntry ?? null) !== true) {
            throw new \LogicException('Invalid manifest entry.');
        }
        $normalized = [];
        foreach ($graph as $key => $chunk) {
            if (
                !is_string($key)
                || !$chunk instanceof \stdClass
                || !is_string($chunk->file ?? null)
            ) {
                throw new \LogicException('Invalid manifest chunk.');
            }
            $chunk = get_object_vars($chunk);
            $file = self::asset($root, $chunk['file']);
            if (
                $key === $entry
                && !str_ends_with($file, '.js')
                && !str_ends_with($file, '.mjs')
            ) {
                throw new \LogicException('Invalid manifest entry script.');
            }
            $css = [];
            foreach (self::strings(array_key_exists('css', $chunk) ? $chunk['css'] : []) as $path) {
                if (!str_ends_with($path, '.css')) {
                    throw new \LogicException('Invalid manifest stylesheet.');
                }
                $css[] = self::asset($root, $path);
            }
            foreach (self::strings(array_key_exists('assets', $chunk) ? $chunk['assets'] : []) as $path) {
                self::asset($root, $path);
            }
            $imports = self::strings(array_key_exists('imports', $chunk) ? $chunk['imports'] : []);
            $dynamic = self::strings(array_key_exists('dynamicImports', $chunk) ? $chunk['dynamicImports'] : []);
            foreach ([...$imports, ...$dynamic] as $dependency) {
                if (!array_key_exists($dependency, $graph)) {
                    throw new \LogicException('Unknown manifest dependency.');
                }
            }
            $normalized[$key] = ['file' => $file, 'css' => $css, 'imports' => $imports];
        }
        $styles = [];
        $visited = [];
        $active = [];
        self::walk($entry, $normalized, $styles, $visited, $active);
        /* Проверяем циклы и в недостижимых статических ветках. */
        foreach (array_keys($normalized) as $key) {
            $unused = [];
            self::walk($key, $normalized, $unused, $visited, $active);
        }
        return new ViteAssets(hash('sha256', $json), array_values(array_unique($styles)), [$normalized[$entry]['file']]);
    }

    private static function path(string $path): string
    {
        if (
            preg_match('~^[A-Za-z0-9_@.-]+(?:/[A-Za-z0-9_@.-]+)*$~D', $path) !== 1
            || array_intersect(explode('/', $path), ['.', '..']) !== []
        ) {
            throw new \LogicException('Invalid Vite path.');
        }
        return $path;
    }

    private static function asset(string $root, string $path): string
    {
        $path = self::path($path);
        $real = realpath($root . '/' . $path);
        if (
            $real === false
            || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)
            || !is_file($real)
            || !is_readable($real)
        ) {
            throw new \LogicException('Missing or unsafe build asset.');
        }
        return '/build/' . $path;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new \LogicException('Invalid manifest list.');
        }
        foreach ($value as $item) {
            if (!is_string($item) || $item === '') {
                throw new \LogicException('Invalid manifest list item.');
            }
        }
        return $value;
    }

    /**
     * @param array<string, array{file: string, css: list<string>, imports: list<string>}> $graph
     * @param list<string> $styles
     * @param array<string, true> $visited
     * @param array<string, true> $active
     */
    private static function walk(string $key, array $graph, array &$styles, array &$visited, array &$active): void
    {
        if (isset($active[$key])) {
            throw new \LogicException('Cyclic static manifest imports.');
        }
        if (isset($visited[$key])) {
            return;
        }
        $active[$key] = true;
        foreach ($graph[$key]['css'] as $css) {
            $styles[] = $css;
        }
        foreach ($graph[$key]['imports'] as $dependency) {
            self::walk($dependency, $graph, $styles, $visited, $active);
        }
        unset($active[$key]);
        $visited[$key] = true;
    }
}
