<?php

declare(strict_types=1);

namespace Sloyka\Installer;

/* POSIX CLI probe runner. Owns an isolated process group, not arbitrary PIDs. */
final class OwnedProcess
{
    /* Run a trusted absolute executable with argv; never pass a shell command. */
    public function run(array $argv, \Closure $started, \Closure $tick, float $timeout, string $cwd, array $environment): int
    {
        $signals = [SIGINT, SIGTERM];
        $previous = [];
        $async = pcntl_async_signals(true);
        $cancelled = false;
        $pair = null;
        $pid = null;
        $owned = false;
        $status = null;

        try {
            foreach ($signals as $signal) {
                $previous[$signal] = pcntl_signal_get_handler($signal);
                pcntl_signal($signal, static function () use (&$cancelled): void {
                    $cancelled = true;
                });
            }

            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            if ($pair === false) {
                throw new \RuntimeException('Cannot create process readiness channel.');
            }
            if ($cancelled) {
                return 130;
            }

            $pid = pcntl_fork();
            if ($pid === -1) {
                $pid = null;
                throw new \RuntimeException('Cannot fork installer child.');
            }
            if ($pid === 0) {
                fclose($pair[0]);
                foreach ($signals as $signal) {
                    pcntl_signal($signal, SIG_DFL);
                }
                /* Do not execute anything until the parent confirms this new group. */
                if (posix_setsid() === -1 || fwrite($pair[1], 'R') !== 1) {
                    exit(125);
                }
                stream_set_timeout($pair[1], 5);
                $go = fread($pair[1], 1);
                fclose($pair[1]);
                if ($go !== 'G') {
                    exit(125);
                }
                if (!chdir($cwd)) {
                    exit(125);
                }
                fclose(STDIN);
                $null = fopen('/dev/null', 'r');
                if ($null === false) {
                    exit(125);
                }
                pcntl_exec($argv[0], array_slice($argv, 1), $environment);
                exit(127);
            }

            fclose($pair[1]);
            unset($pair[1]);
            stream_set_timeout($pair[0], 5);
            if (
                fread($pair[0], 1) !== 'R'
                || posix_getpgid($pid) !== $pid
                || posix_getsid($pid) !== $pid
            ) {
                throw new \RuntimeException('Child process group ownership not confirmed.');
            }
            $owned = true;
            if ($cancelled) {
                return 130;
            }
            if (fwrite($pair[0], 'G') !== 1) {
                throw new \RuntimeException('Cannot start confirmed child.');
            }
            fclose($pair[0]);
            unset($pair[0]);

            $started($pid);
            $deadline = hrtime(true) + (int) ($timeout * 1_000_000_000);
            while (true) {
                if ($cancelled) {
                    return 130;
                }
                if (hrtime(true) >= $deadline) {
                    return 124;
                }
                $this->reap($pid, $status);
                if ($status !== null) {
                    $code = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 128 + pcntl_wtermsig($status);
                    /* A normal exit must not leave installer subprocesses behind. */
                    if ($this->groupExists($pid)) {
                        throw new \RuntimeException('Child exited while its process group was still active.');
                    }

                    return $cancelled ? 130 : $code;
                }
                $tick();
                usleep(30000);
            }
        } finally {
            try {
                if (is_array($pair)) {
                    foreach ($pair as $stream) {
                        if (is_resource($stream)) {
                            fclose($stream);
                        }
                    }
                }
                if ($pid !== null && $pid > 0) {
                    $this->stop($pid, $owned, $status);
                }
            } finally {
                foreach ($previous as $signal => $handler) {
                    pcntl_signal($signal, $handler);
                }
                pcntl_async_signals($async);
            }
        }
    }

    private function reap(int $pid, ?int &$status): void
    {
        if ($status !== null) {
            return;
        }
        $result = pcntl_waitpid($pid, $raw, WNOHANG);
        if ($result === $pid) {
            $status = $raw;
        } elseif ($result === -1 && pcntl_get_last_error() !== PCNTL_EINTR) {
            throw new \RuntimeException('Cannot confirm child exit.');
        }
    }

    private function groupExists(int $pid): bool
    {
        if (posix_kill(-$pid, 0)) {
            return true;
        }
        if (posix_get_last_error() !== 3) { /* POSIX ESRCH */
            throw new \RuntimeException('Cannot inspect owned process group.');
        }

        return false;
    }

    /* Escalate only for this owned group; never clean up a project if exit is unconfirmed. */
    private function stop(int $pid, bool $owned, ?int &$status): void
    {
        foreach ([SIGTERM => 1.0, SIGKILL => 3.0] as $signal => $grace) {
            $this->reap($pid, $status);
            $alive = $owned ? $this->groupExists($pid) : $status === null;
            if (!$alive && $status !== null) {
                return;
            }
            if ($alive) {
                posix_kill($owned ? -$pid : $pid, $signal);
            }
            $deadline = hrtime(true) + (int) ($grace * 1_000_000_000);
            do {
                $this->reap($pid, $status);
                if ($status !== null && (!$owned || !$this->groupExists($pid))) {
                    return;
                }
                usleep(30000);
            } while (hrtime(true) < $deadline);
        }

        throw new \RuntimeException('Owned process group shutdown not confirmed; preserve staging directory.');
    }
}
