<?php

declare(strict_types=1);

namespace Sloyka\Core\Traits;

use Symfony\Component\VarDumper\VarDumper;

/*
 * Диагностический вывод с сохранением fluent-цепочки.
 * Не предназначен для вывода секретов или данных пользователя в production.
 */
trait Dumpable
{
    public function dump(mixed ...$args): static
    {
        $value = method_exists($this, '__debugInfo') ? $this->__debugInfo() : $this;
        VarDumper::dump($value);

        foreach ($args as $arg) {
            VarDumper::dump($arg);
        }

        return $this;
    }

    public function dd(mixed ...$args): never
    {
        $this->dump(...$args);

        exit(1);
    }
}
