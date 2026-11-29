<?php

declare(strict_types=1);

namespace Framework\Http;

use Framework\Core\Module;
use Framework\Core\Registration;

use function DI\autowire;
use function DI\value;

/** Регистрирует HTTP entrypoint без выбора маршрутизатора или kernel. */
final readonly class HttpModule implements Module
{
    /** @param list<string> $allowedHosts */
    public function __construct(private array $allowedHosts = ['localhost', '127.0.0.1', '[::1]'])
    {
    }

    public function id(): string
    {
        return 'http';
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return [];
    }

    public function register(Registration $registration): void
    {
        $registration->define(HostPolicy::class, value(new HostPolicy($this->allowedHosts)));
        $registration->define(HttpEntrypoint::class, autowire());
    }
}
