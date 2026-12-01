<?php

declare(strict_types=1);

namespace Sloyka\Console\Generators;

/* Owner-controlled application tree; exclusive creation, no hostile-writer race guarantee. */
final class ScaffoldWriter
{
    private readonly string $root;

    private readonly int $owner;

    public function __construct(string $root)
    {
        $root = rtrim($root, '/');
        if (
            $root === ''
            || realpath($root) !== $root
            || !function_exists('posix_geteuid')
        ) {
            throw new \RuntimeException('Generation requires a canonical owner-controlled application root and ext-posix.');
        }
        $this->root = $root;
        $this->owner = posix_geteuid();
        $this->directoryIdentity($root);
    }

    /**
     * @param non-empty-list<string> $base Existing first directory, then optional subdirectories
     * @param non-empty-list<string> $parts Validated name segments
     */
    public function write(array $base, array $parts, string $extension, string $content): string
    {
        $page = $extension === '.vue';
        $allowed = $page
            ? [['resources', 'js', 'Pages']]
            : [['app', 'Http', 'Controllers'], ['app', 'Http', 'Middleware'], ['app', 'Models'],
                ['app', 'Services'], ['app', 'Repositories'], ['app', 'DTO']];
        if (
            !in_array($extension, ['.php', '.vue'], true)
            || !in_array($base, $allowed, true)
            || Name::segments(implode('/', $parts), $page) !== $parts
        ) {
            throw new \InvalidArgumentException('Invalid generator target.');
        }
        $leaf = array_pop($parts);
        $directories = [...$base, ...$parts];
        $relative = implode('/', $directories) . '/' . $leaf . $extension;
        $path = $this->root;
        $known = [$path => $this->directoryIdentity($path)];
        $created = [];
        $file = null;
        $identity = null;
        $stream = null;
        $complete = false;
        try {
            foreach ($directories as $index => $segment) {
                $this->assertDirectories($known);
                $this->assertCase($path, $segment);
                $path .= '/' . $segment;
                clearstatcache(true, $path);
                if (@lstat($path) === false) {
                    if ($index === 0 || !@mkdir($path, 0700)) {
                        throw new \RuntimeException('Required application directory is missing or cannot be created.');
                    }
                    $created[$path] = $this->directoryIdentity($path);
                }
                $known[$path] = $this->directoryIdentity($path);
            }
            $this->assertDirectories($known);
            $name = $leaf . $extension;
            $this->assertCase($path, $name);
            $file = $path . '/' . $name;
            clearstatcache(true, $file);
            if (@lstat($file) !== false) {
                throw new \RuntimeException('Target already exists; nothing overwritten.');
            }
            $stream = @fopen($file, 'x+b');
            if ($stream === false) {
                $stream = null;
                throw new \RuntimeException('Cannot exclusively create target.');
            }
            $identity = $this->fileIdentity(fstat($stream));
            $this->assertDirectories($known);
            if (
                !$this->sameFile($file, $identity)
                || !chmod($file, 0644)
                || @fwrite($stream, $content) !== strlen($content)
                || !@fflush($stream)
            ) {
                throw new \RuntimeException('Cannot write generated file.');
            }
            $this->assertDirectories($known);
            clearstatcache(true, $file);
            if (!$this->sameFile($file, $identity)) {
                throw new \RuntimeException('Generated target changed.');
            }
            $closed = fclose($stream);
            $stream = null;
            if (!$closed) {
                throw new \RuntimeException('Cannot close generated file.');
            }
            $complete = true;

            return $relative;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (!$complete && $this->directoriesUnchanged($known)) {
                if ($file !== null && $identity !== null && $this->sameFile($file, $identity)) {
                    @unlink($file);
                }
                foreach (array_reverse($created, true) as $directory => $original) {
                    if ($this->sameDirectory($directory, $original)) {
                        @rmdir($directory);
                    }
                }
            }
        }
    }

    /**
     * @return array{int, int}
     */
    private function directoryIdentity(string $path): array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (
            $stat === false
            || ($stat['mode'] & 0170000) !== 0040000
            || $stat['uid'] !== $this->owner
            || ($stat['mode'] & 0022) !== 0
            || realpath($path) !== $path
        ) {
            throw new \RuntimeException('Expected an owner-controlled real directory.');
        }

        return [$stat['dev'], $stat['ino']];
    }

    /**
     * @param array<mixed>|false $stat
     *
     * @return array{int, int}
     */
    private function fileIdentity(array|false $stat): array
    {
        if (
            $stat === false
            || ($stat['mode'] & 0170000) !== 0100000
            || $stat['uid'] !== $this->owner
            || $stat['nlink'] !== 1
        ) {
            throw new \RuntimeException('Expected an owned regular file without links.');
        }

        return [$stat['dev'], $stat['ino']];
    }

    /**
     * @param array<string, array{int, int}> $known
     */
    private function assertDirectories(array $known): void
    {
        foreach ($known as $path => $identity) {
            if (!$this->sameDirectory($path, $identity)) {
                throw new \RuntimeException('Application directory changed.');
            }
        }
    }

    /**
     * @param array<string, array{int, int}> $known
     */
    private function directoriesUnchanged(array $known): bool
    {
        try {
            $this->assertDirectories($known);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * @param array{int, int} $identity
     */
    private function sameDirectory(string $path, array $identity): bool
    {
        try {
            return $this->directoryIdentity($path) === $identity;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * @param array{int, int} $identity
     */
    private function sameFile(string $path, array $identity): bool
    {
        clearstatcache(true, $path);
        try {
            return $this->fileIdentity(@lstat($path)) === $identity;
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function assertCase(string $parent, string $name): void
    {
        $entries = @scandir($parent);
        if ($entries === false) {
            throw new \RuntimeException('Cannot inspect application directory.');
        }
        foreach ($entries as $entry) {
            if ($entry !== $name && strcasecmp($entry, $name) === 0) {
                throw new \RuntimeException('Case-insensitive path collision.');
            }
        }
    }
}
