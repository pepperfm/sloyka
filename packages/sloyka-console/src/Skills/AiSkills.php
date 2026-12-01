<?php

declare(strict_types=1);

namespace Sloyka\Console\Skills;

use Composer\InstalledVersions;

/*
 * Versioned Markdown skills from installed modules; no bootstrap or network.
 * The application directory must be controlled by its owner.
 */
final class AiSkills
{
    private const array MODULES = [
        'core' => ['sloyka-development', 'sloyka-testing'],
        'http' => ['sloyka-http'],
        'routing' => ['sloyka-routing'],
        'frontend' => ['sloyka-inertia'],
        'session' => ['sloyka-session'],
        'database' => ['sloyka-database'],
        'types' => ['sloyka-contracts'],
        'console' => ['sloyka-console'],
    ];

    /**
     * @return array<string, string>
     */
    public static function installed(): array
    {
        $sources = [];
        foreach (self::MODULES as $module => $names) {
            $package = "pepperfm/sloyka-$module";
            $root = $module === 'console' ? dirname(__DIR__, 2) : (
                InstalledVersions::isInstalled($package) ? InstalledVersions::getInstallPath($package) : null
            );
            if ($root === null) {
                continue;
            }
            foreach ($names as $name) {
                $file = "$root/resources/ai/skills/$name/SKILL.md";
                if (is_file($file)) {
                    $sources[$name] = self::read($file);
                }
            }
        }

        return $sources;
    }

    /**
     * @param array<string, string> $sources Skill name and installed Markdown content
     *
     * @return list<string>
     */
    public static function sync(string $root, string $agent, bool $update, array $sources): array
    {
        $target = match ($agent) {
            'codex' => '.agents',
            'claude' => '.claude',
            default => throw new \InvalidArgumentException('Choose codex or claude.'),
        };
        $allowed = array_merge(...array_values(self::MODULES));
        foreach ($sources as $name => $content) {
            if (!in_array($name, $allowed, true) || !str_starts_with($content, "---\nname: $name\n")) {
                throw new \RuntimeException('Invalid bundled skill.');
            }
        }
        if ($sources === []) {
            throw new \RuntimeException('No installed Sloyka skills found.');
        }

        $root = realpath($root) ?: throw new \RuntimeException('Invalid application root.');
        $directory = self::directory(self::directory($root, $target), 'skills');
        $manifest = "$directory/.sloyka-skills.json";
        $previous = [];
        if (file_exists($manifest) || is_link($manifest)) {
            $previous = json_decode(self::read($manifest), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($previous)) {
                throw new \RuntimeException('Invalid Sloyka skill manifest.');
            }
            foreach ($previous as $name => $hash) {
                if (!in_array($name, $allowed, true) || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
                    throw new \RuntimeException('Invalid Sloyka skill manifest entry.');
                }
            }
        }

        $messages = [];
        $managed = $previous;
        foreach ($sources as $name => $content) {
            $folder = self::directory($directory, $name);
            $file = "$folder/SKILL.md";
            if (file_exists($file) || is_link($file)) {
                $old = self::read($file);
                if (($previous[$name] ?? null) !== hash('sha256', $old)) {
                    $messages[] = "Preserved user skill $name";
                    continue;
                }
                if (!$update || $old === $content) {
                    $messages[] = "Unchanged $name";
                    continue;
                }
                self::write($file, $content, true);
                $messages[] = "Updated $name";
            } else {
                self::write($file, $content, false);
                $messages[] = "Installed $name";
            }
            $managed[$name] = hash('sha256', $content);
        }
        /* Preserve skills for removed modules rather than deleting user data. */
        foreach (array_diff_key($previous, $sources) as $name => $hash) {
            $messages[] = "Preserved $name (module not available; review manually)";
        }
        if ($managed !== $previous || !is_file($manifest)) {
            ksort($managed);
            self::write($manifest, json_encode($managed, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n", is_file($manifest));
        }

        return $messages;
    }

    private static function directory(string $parent, string $name): string
    {
        $path = "$parent/$name";
        clearstatcache(true, $path);
        if (is_link($path) || (file_exists($path) && !is_dir($path))) {
            throw new \RuntimeException('Skill destination must be a real directory.');
        }
        if (!is_dir($path) && !mkdir($path, 0755)) {
            throw new \RuntimeException('Cannot create skill directory.');
        }

        return $path;
    }

    private static function read(string $path): string
    {
        clearstatcache(true, $path);
        $stat = lstat($path);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1) {
            throw new \RuntimeException('Expected a regular skill file without links.');
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('Cannot read skill file.');
        }

        return $content;
    }

    private static function write(string $path, string $content, bool $replace): void
    {
        if (!$replace) {
            $stream = fopen($path, 'xb');
            if ($stream === false) {
                throw new \RuntimeException('Cannot create skill file.');
            }
            try {
                if (fwrite($stream, $content) !== strlen($content)) {
                    throw new \RuntimeException('Cannot write skill file.');
                }
            } finally {
                fclose($stream);
            }

            return;
        }

        self::read($path);
        $temp = tempnam(dirname($path), '.sloyka-');
        if ($temp === false) {
            throw new \RuntimeException('Cannot stage skill update.');
        }
        try {
            if (file_put_contents($temp, $content) !== strlen($content) || !chmod($temp, 0644) || !rename($temp, $path)) {
                throw new \RuntimeException('Cannot update skill file.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
