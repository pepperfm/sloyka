<?php

declare(strict_types=1);

namespace Sloyka\Installer;

/* Only explicitly listed regular files are part of an installer template. */
final class Template
{
    /**
     * @return list<string>
     */
    public static function files(string $root, string $preset): array
    {
        if (!in_array($preset, ['http', 'vue'], true)) {
            throw new \RuntimeException('Unknown template preset.');
        }

        $manifest = self::regularFile($root, 'distribution.json');
        $contents = file_get_contents($manifest);
        if ($contents === false) {
            throw new \RuntimeException('Cannot read template distribution manifest.');
        }
        $data = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        $files = $data['templates'][$preset] ?? null;
        if (
            !is_array($files)
            || !array_is_list($files)
            || $files === []
        ) {
            throw new \RuntimeException('Invalid template distribution manifest.');
        }

        $seen = [];
        foreach ($files as $file) {
            if (!is_string($file) || isset($seen[$file])) {
                throw new \RuntimeException('Invalid or duplicate template path.');
            }
            self::regularFile($root, 'templates/' . $preset . '/' . $file);
            $seen[$file] = true;
        }

        return $files;
    }

    /* Reject links in every component, not only in the final file. */
    public static function regularFile(string $root, string $relative): string
    {
        if (
            !is_dir($root)
            || is_link($root)
            || $relative === ''
        ) {
            throw new \RuntimeException('Invalid distribution root or path.');
        }
        $parts = explode('/', $relative);
        $path = $root;
        foreach ($parts as $index => $part) {
            if (
                $part === ''
                || $part === '.'
                || $part === '..'
                || preg_match('/^[A-Za-z0-9._-]+$/D', $part) !== 1
            ) {
                throw new \RuntimeException('Unsafe distribution path.');
            }
            $path .= '/' . $part;
            clearstatcache(true, $path);
            if (is_link($path)) {
                throw new \RuntimeException('Distribution links are not allowed.');
            }
            if ($index < count($parts) - 1 ? !is_dir($path) : !is_file($path)) {
                throw new \RuntimeException('Missing or non-regular distribution entry.');
            }
        }

        return $path;
    }
}
