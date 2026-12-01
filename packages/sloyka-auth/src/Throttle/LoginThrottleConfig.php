<?php

declare(strict_types=1);

namespace Sloyka\Auth\Throttle;

/*
 * Явное приватное файловое хранилище для одного хоста.
 */
final readonly class LoginThrottleConfig
{
    public function __construct(
        public string $storageDir,
        public string $publicDir,
        public int $addressLimit = 30,
        public int $loginLimit = 5,
        public int $windowSeconds = 60,
    ) {
        if (
            $addressLimit < 1
            || $loginLimit < 1
            || $windowSeconds < 1
            || $windowSeconds > 86400
        ) {
            throw new \InvalidArgumentException('Invalid login throttling policy.');
        }
    }

    public function storagePath(): string
    {
        $path = realpath($this->storageDir);
        $public = realpath($this->publicDir);
        if (
            $path === false
            || $public === false
            || !is_dir($path)
            || !is_dir($public)
            || $path === $public
            || str_starts_with($path, rtrim($public, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            || !is_readable($path)
            || !is_writable($path)
        ) {
            throw new \LogicException('Invalid private login limiter storage.');
        }

        $stat = stat($path);
        $uid = posix_geteuid();
        if ($stat === false || $stat['uid'] !== $uid || ($stat['mode'] & 0777) !== 0700) {
            throw new \LogicException('Login limiter directory must be owned by the runtime user and have mode 0700.');
        }

        for ($parent = dirname($path); $parent !== $path; $parent = dirname($parent)) {
            $stat = stat($parent);
            if (
                $stat === false
                || !in_array($stat['uid'], [0, $uid], true)
                || (($stat['mode'] & 0022) !== 0 && ($stat['mode'] & 01000) === 0)
            ) {
                throw new \LogicException('Unsafe login limiter directory ancestor.');
            }
            if ($parent === dirname($parent)) {
                break;
            }
        }

        return $path;
    }
}
