<?php

declare(strict_types=1);

namespace Sloyka\Types\Generation;

use Sloyka\Types\ContractGenerator;

/*
 * Только три owned TS-файла, validate before write, per-file atomic replacement.
 */
final class GeneratedFiles
{
    /**
     * @param array{contracts: string, pages: string, routes: string} $files
     */
    public function synchronize(
        string $projectRoot,
        array $files,
        bool $check = false,
        string $relativeDirectory = 'src/generated'
    ): void {
        /* Require an explicit canonical absolute root; do not silently follow aliases. */
        $projectRoot = rtrim($projectRoot, DIRECTORY_SEPARATOR);
        $root = realpath($projectRoot);
        if (
            $projectRoot === ''
            || $root === false
            || $root !== $projectRoot
            || !is_dir($root)
            || is_link($projectRoot)
        ) {
            throw new \LogicException('Invalid project root.');
        }
        $directory = $this->directory($root, $relativeDirectory);
        $expected = [];
        foreach (['contracts', 'pages', 'routes'] as $name) {
            $content = $files[$name];
            if (
                !str_starts_with($content, ContractGenerator::HEADER)
                || preg_match('//u', $content) !== 1
            ) {
                throw new \LogicException("Invalid generated content: $name");
            }
            $expected["$name.ts"] = $content;
        }
        $exists = is_dir($directory);
        if (
            is_link($directory)
            || (!$exists && file_exists($directory))
            || ($exists && realpath($directory) !== $directory)
        ) {
            throw new \LogicException('Unsafe generated directory.');
        }
        $current = [];
        if ($exists) {
            $entries = scandir($directory);
            if ($entries === false) {
                throw new \LogicException('Cannot inspect generated directory.');
            }
            foreach (array_diff($entries, ['.', '..']) as $entry) {
                $path = "$directory/$entry";
                if (
                    !isset($expected[$entry])
                    || is_link($path)
                    || !is_file($path)
                    || !is_readable($path)
                ) {
                    throw new \LogicException("Unexpected or unsafe generated file: $entry");
                }
                $stat = stat($path);
                if ($stat === false || $stat['nlink'] !== 1) {
                    throw new \LogicException("Unsafe linked generated file: $entry");
                }
                $bytes = file_get_contents($path);
                if ($bytes === false || !str_starts_with($bytes, ContractGenerator::HEADER)) {
                    throw new \LogicException("Refusing to overwrite non-owned file: $entry");
                }
                $current[$entry] = $bytes;
            }
        }
        $changed = array_filter(
            $expected,
            static fn(string $content, string $name): bool => ($current[$name] ?? null) !== $content,
            ARRAY_FILTER_USE_BOTH
        );
        if ($changed === []) {
            return;
        }
        if ($check) {
            throw new \LogicException('Missing or stale generated files: ' . implode(', ', array_keys($changed)));
        }
        if (!$exists && !mkdir($directory, 0755)) {
            throw new \LogicException('Cannot create generated directory.');
        }
        $this->replace($directory, $changed);
    }

    /*
     * Parents must already exist and must not be aliases; only the last directory may be created.
     */
    private function directory(string $root, string $relativeDirectory): string
    {
        if (
            strlen($relativeDirectory) > 1024
            || preg_match('~^[A-Za-z0-9_][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)*$~D', $relativeDirectory) !== 1
        ) {
            throw new \LogicException('Invalid relative generated directory.');
        }

        $parts = explode('/', $relativeDirectory);
        $leaf = array_pop($parts);
        $directory = $root;
        foreach ($parts as $part) {
            $directory .= "/$part";
            if (
                is_link($directory)
                || !is_dir($directory)
                || realpath($directory) !== $directory
            ) {
                throw new \LogicException('Expected real generated parent directory.');
            }
        }

        return "$directory/$leaf";
    }

    /**
     * @param array<string, string> $files
     */
    private function replace(string $directory, array $files): void
    {
        $staged = [];
        try {
            foreach ($files as $name => $content) {
                $temporary = tempnam($directory, '.types-');
                if ($temporary === false) {
                    throw new \LogicException("Cannot stage generated file: $name");
                }
                $staged[$name] = $temporary;
                if (
                    dirname($temporary) !== $directory
                    || file_put_contents($temporary, $content) !== strlen($content)
                    || !chmod($temporary, 0644)
                ) {
                    throw new \LogicException("Cannot stage generated file: $name");
                }
            }
            foreach ($staged as $name => $temporary) {
                if (!rename($temporary, "$directory/$name")) {
                    throw new \LogicException("Cannot replace generated file: $name");
                }
                unset($staged[$name]);
            }
        } finally {
            foreach ($staged as $temporary) {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }
}
