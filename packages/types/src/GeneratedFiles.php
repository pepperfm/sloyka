<?php

declare(strict_types=1);

namespace Framework\Types;

/* Только три owned TS-файла, validate before write, per-file atomic replacement. */
final class GeneratedFiles
{
    /** @param array{contracts: string, pages: string, routes: string} $files */
    public function synchronize(string $projectRoot, array $files, bool $check = false): void
    {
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
        $source = $root . '/src';
        if (is_link($source) || !is_dir($source)) {
            throw new \LogicException('Expected real src directory.');
        }
        $directory = $source . '/generated';
        $expected = [];
        foreach (['contracts', 'pages', 'routes'] as $name) {
            $content = $files[$name];
            if (
                !str_starts_with($content, ContractGenerator::HEADER)
                || preg_match('//u', $content) !== 1
            ) {
                throw new \LogicException('Invalid generated content: ' . $name);
            }
            $expected[$name . '.ts'] = $content;
        }
        $exists = is_dir($directory);
        if (is_link($directory) || (!$exists && file_exists($directory))) {
            throw new \LogicException('Unsafe generated directory.');
        }
        $current = [];
        if ($exists) {
            $entries = scandir($directory);
            if ($entries === false) {
                throw new \LogicException('Cannot inspect generated directory.');
            }
            foreach (array_diff($entries, ['.', '..']) as $entry) {
                $path = $directory . '/' . $entry;
                if (
                    !isset($expected[$entry])
                    || is_link($path)
                    || !is_file($path)
                    || !is_readable($path)
                ) {
                    throw new \LogicException('Unexpected or unsafe generated file: ' . $entry);
                }
                $stat = stat($path);
                if ($stat === false || $stat['nlink'] !== 1) {
                    throw new \LogicException('Unsafe linked generated file: ' . $entry);
                }
                $bytes = file_get_contents($path);
                if ($bytes === false || !str_starts_with($bytes, ContractGenerator::HEADER)) {
                    throw new \LogicException('Refusing to overwrite non-owned file: ' . $entry);
                }
                $current[$entry] = $bytes;
            }
        }
        $changed = array_filter($expected, static fn (string $content, string $name): bool => ($current[$name] ?? null) !== $content, ARRAY_FILTER_USE_BOTH);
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

    /** @param array<string, string> $files */
    private function replace(string $directory, array $files): void
    {
        $staged = [];
        try {
            foreach ($files as $name => $content) {
                $temporary = tempnam($directory, '.types-');
                if ($temporary === false) {
                    throw new \LogicException('Cannot stage generated file: ' . $name);
                }
                $staged[$name] = $temporary;
                if (
                    dirname($temporary) !== $directory
                    || file_put_contents($temporary, $content) !== strlen($content)
                    || !chmod($temporary, 0644)
                ) {
                    throw new \LogicException('Cannot stage generated file: ' . $name);
                }
            }
            foreach ($staged as $name => $temporary) {
                if (!rename($temporary, $directory . '/' . $name)) {
                    throw new \LogicException('Cannot replace generated file: ' . $name);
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
