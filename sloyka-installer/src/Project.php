<?php

declare(strict_types=1);

namespace Sloyka\Installer;

use Symfony\Component\Console\Output\OutputInterface;

final class Project
{
    /* Resolve only executable files from the user's PATH; no shell expansion. */
    public static function executable(string $name): string
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            if ($directory === '' || !str_starts_with($directory, '/')) {
                continue;
            }
            $path = realpath($directory . '/' . $name);
            if (
                $path !== false
                && is_file($path)
                && is_executable($path)
            ) {
                return $path;
            }
        }

        throw new \RuntimeException("Executable required: $name");
    }

    /* Preserve user auth/cache/registry settings but not project path or policy overrides. */
    /**
     * @return array<string, string>
     */
    private function environment(string $stage, bool $composer): array
    {
        $environment = getenv();
        $allowed = ['COMPOSER_HOME', 'COMPOSER_AUTH', 'COMPOSER_CACHE_DIR',
            'COMPOSER_CACHE_READ_ONLY', 'COMPOSER_DISABLE_NETWORK', 'COMPOSER_CAFILE',
            'COMPOSER_CAPATH', 'COMPOSER_ALLOW_SUPERUSER'];
        foreach (array_keys($environment) as $key) {
            if (
                (str_starts_with($key, 'COMPOSER') && (!$composer || !in_array($key, $allowed, true)))
                || str_starts_with($key, 'GIT_')
                || str_starts_with($key, 'TASKS_DB_')
                || str_starts_with($key, 'SLOYKA_DB_')
                || in_array($key, ['TASKS_VITE_ORIGIN', 'TASKS_SESSION_DIR', 'SLOYKA_VITE_ORIGIN', 'SLOYKA_SESSION_DIR', 'SLOYKA_APP_DEBUG'], true)
                || $key === 'INIT_CWD'
            ) {
                unset($environment[$key]);
            }
        }
        /* Explicit settings also override user-level Composer path configuration. */
        if ($composer) {
            $environment['COMPOSER'] = $stage . '/composer.json';
            $environment['COMPOSER_VENDOR_DIR'] = $stage . '/vendor';
            $environment['COMPOSER_BIN_DIR'] = $stage . '/vendor/bin';
            $environment['COMPOSER_NO_INTERACTION'] = '1';
        }
        /* Git's template directory is user-configurable; never copy external hooks. */
        $environment['GIT_TEMPLATE_DIR'] = '';
        return $environment;
    }

    /* Installation assumes an owner-controlled parent, not a shared writable directory. */
    /**
     * @return array{int, int}
     */
    private function identity(string $path, bool $private = false): array
    {
        clearstatcache(true, $path);
        $stat = lstat($path);
        if (
            $stat === false
            || ($stat['mode'] & 0170000) !== 0040000
            || $stat['uid'] !== posix_geteuid()
            || ($stat['mode'] & 0022) !== 0
            || ($private && ($stat['mode'] & 0077) !== 0)
        ) {
            throw new \RuntimeException('Installation requires an owner-controlled directory.');
        }
        return [$stat['dev'], $stat['ino']];
    }

    /**
     * @param array{int, int} $expected
     */
    private function assertIdentity(string $path, array $expected, bool $private = false): void
    {
        if ($this->identity($path, $private) !== $expected) {
            throw new \RuntimeException('Installation directory changed; incomplete state preserved.');
        }
    }

    /* Local installation stages all work before reserving the final directory. */
    public function create(
        string $name,
        string $preset,
        bool $install,
        bool $git,
        string $database,
        OutputInterface $output,
    ): int {
        if (
            preg_match('/^[a-z][a-z0-9-]{0,62}$/D', $name) !== 1
            || !in_array($preset, ['http', 'vue'], true)
        ) {
            throw new \RuntimeException('Invalid name or preset.');
        }
        $parent = getcwd();
        if (
            $parent === false
            || !is_dir($parent)
            || !is_writable($parent)
        ) {
            throw new \RuntimeException('Current directory is not writable.');
        }
        $parentIdentity = $this->identity($parent);
        $target = $parent . '/' . $name;
        clearstatcache(true, $target);
        if (file_exists($target) || is_link($target)) {
            throw new \RuntimeException('Destination already exists.');
        }
        $commands = [];
        if ($install) {
            $commands[] = [self::executable('composer'), 'update', '--no-interaction', '--no-plugins', '--no-scripts', '--prefer-dist'];
            if ($preset === 'vue') {
                $bun = self::executable('bun');
                $commands[] = [PHP_BINARY, 'bake', 'types:generate'];
                $commands[] = [$bun, 'install', '--frozen-lockfile'];
                $commands[] = [$bun, 'run', 'build'];
                $commands[] = [$bun, 'run', 'typecheck'];
            }
        }
        if ($preset === 'vue' && !extension_loaded('pdo_pgsql')) {
            throw new \RuntimeException('Vue preset requires ext-pdo_pgsql.');
        }
        if ($git) {
            $commands[] = [self::executable('git'), 'init', '--quiet', '--template='];
        }
        $stage = $parent . '/.sloyka-' . $name . '-' . bin2hex(random_bytes(8));
        if (!mkdir($stage, 0700)) {
            throw new \RuntimeException('Cannot create private staging directory.');
        }
        $stageIdentity = $this->identity($stage, true);
        $marker = '.sloyka-incomplete';
        try {
            $this->write($stage . '/' . $marker, "Installation incomplete; inspect before retrying.\n");
            $this->copyTemplate(dirname(__DIR__), $preset, $stage);
            $manifest = $stage . '/composer.json';
            $contents = file_get_contents($manifest);
            if ($contents === false) {
                throw new \RuntimeException('Cannot read application manifest.');
            }
            $data = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
            $data['name'] = "sloyka/$name";
            if (file_put_contents($manifest, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n") === false) {
                throw new \RuntimeException('Cannot write application manifest.');
            }
            if ($preset === 'vue') {
                if (!mkdir($stage . '/storage', 0700) || !mkdir($stage . '/storage/sessions', 0700)) {
                    throw new \RuntimeException('Cannot prepare private session storage.');
                }
                if ($database === 'configure') {
                    /* Real local configuration, no secrets and no database operations. */
                    $sample = file_get_contents($stage . '/config/database.local.example.php');
                    if ($sample === false) {
                        throw new \RuntimeException('Missing local database configuration template.');
                    }
                    $sample = str_replace("'name' => '',", "'name' => '" . str_replace('-', '_', $name) . "',", $sample);
                    $this->write($stage . '/config/database.local.php', $sample);
                    chmod($stage . '/config/database.local.php', 0600);
                }
            }

            $runner = new OwnedProcess();
            foreach ($commands as $argv) {
                if ($argv[1] === 'update' && is_file($stage . '/composer.lock')) {
                    $argv[1] = 'install';
                }
                $label = basename($argv[0]) . ' ' . $argv[1];
                $this->assertIdentity($parent, $parentIdentity);
                $this->assertIdentity($stage, $stageIdentity, true);
                $output->writeln('> ' . $label);
                $code = $runner->run(
                    $argv,
                    static fn(int $pid) => null,
                    static fn() => null,
                    300,
                    $stage,
                    $this->environment($stage, in_array($argv[1], ['update', 'install'], true) && $argv[0] === $commands[0][0])
                );
                if ($code !== 0) {
                    $output->writeln("Installation stopped: $label (exit $code).");
                    return $code === 130 ? 130 : 1;
                }
            }

            /* Exclusive mkdir is the no-overwrite boundary. No rename over existing */
            /* directories. Publish top-level entries into the reservation, with a */
            /* marker until the final move completes; never delete someone else's files. */
            $this->assertIdentity($parent, $parentIdentity);
            $this->assertIdentity($stage, $stageIdentity, true);
            clearstatcache(true, $target);
            if (
                file_exists($target)
                || is_link($target)
                || !mkdir($target, 0700)
            ) {
                throw new \RuntimeException('Destination appeared during installation.');
            }
            $targetIdentity = $this->identity($target, true);
            $this->write($target . '/' . $marker, 'Installation incomplete; staging: ' . basename($stage) . "\n");
            foreach (new \FilesystemIterator($stage, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO) as $entry) {
                if (!$entry instanceof \SplFileInfo) {
                    throw new \RuntimeException('Unexpected staging directory entry.');
                }
                $file = $entry->getFilename();
                if ($file === $marker) {
                    continue;
                }
                $this->assertIdentity($parent, $parentIdentity);
                $this->assertIdentity($stage, $stageIdentity, true);
                $this->assertIdentity($target, $targetIdentity, true);
                $destination = $target . '/' . $file;
                clearstatcache(true, $destination);
                if (
                    file_exists($destination)
                    || is_link($destination)
                    || !rename($entry->getPathname(), $destination)
                ) {
                    throw new \RuntimeException('Cannot publish staged project; incomplete destination preserved.');
                }
            }
            $this->assertIdentity($parent, $parentIdentity);
            $this->assertIdentity($stage, $stageIdentity, true);
            $this->assertIdentity($target, $targetIdentity, true);
            if (
                !unlink($stage . '/' . $marker)
                || !rmdir($stage)
                || !unlink($target . '/' . $marker)
            ) {
                throw new \RuntimeException('Cannot finalize installation; inspect destination.');
            }
            $output->writeln("Created $name.");
            $output->writeln("cd $name");
            if (!$install) {
                $output->writeln('composer install');
            }
            if ($preset === 'vue') {
                if (!$install) {
                    $output->writeln('php bake types:generate');
                    $output->writeln('bun install --frozen-lockfile');
                }
                $output->writeln('PostgreSQL is optional for the welcome page; configure it when needed using README.md.');
                $output->writeln('php bake dev');
                $output->writeln('http://127.0.0.1:45174/');
            } else {
                $output->writeln('php bake serve');
                $output->writeln('http://127.0.0.1:8000/');
            }
            return 0;
        } finally {
            if (is_dir($stage)) {
                $output->writeln('Incomplete staging preserved: ' . basename($stage));
            }
        }
    }

    private function copyTemplate(string $root, string $preset, string $target): void
    {
        foreach (Template::files($root, $preset) as $relative) {
            $source = Template::regularFile($root, 'templates/' . $preset . '/' . $relative);
            $destination = $target . '/' . $relative;
            $directory = dirname($destination);
            if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
                throw new \RuntimeException('Cannot create template directory.');
            }
            $data = file_get_contents($source);
            if ($data === false) {
                throw new \RuntimeException('Cannot read template file.');
            }
            $this->write($destination, $data);
            if (!chmod($destination, is_executable($source) ? 0700 : 0600)) {
                throw new \RuntimeException('Cannot set template file permissions.');
            }
        }
    }

    private function write(string $path, string $content): void
    {
        $stream = fopen($path, 'xb');
        if ($stream === false) {
            throw new \RuntimeException('Cannot create project file.');
        }
        try {
            if (fwrite($stream, $content) !== strlen($content)) {
                throw new \RuntimeException('Cannot write project file.');
            }
        } finally {
            fclose($stream);
        }
    }
}
