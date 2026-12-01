<?php

declare(strict_types=1);

namespace Sloyka\Core;

use Sloyka\Core\Composition\Declarations;
use DI\Container;

final readonly class Application
{
    /**
     * @internal
     */
    public function __construct(private Container $container, private Declarations $snapshot)
    {
    }

    /**
     * @return array<never, never>
     */
    public function __debugInfo(): array
    {
        return [];
    }

    public static function configure(string $projectPath): ApplicationBuilder
    {
        return new ApplicationBuilder($projectPath);
    }

    /**
     * Разрешение entrypoint на composition boundary.
     * Нативный контейнер и его служебные интерфейсы доступны PHP-DI;
     * их использование для изменения графа и передачи контейнера бизнес-коду не поддерживается.
     *
     * @template T of object
     *
     * @param class-string<T>|string $id
     *
     * @return ($id is class-string<T> ? T : mixed)
     */
    public function get(string $id): mixed
    {
        return $this->container->get($id);
    }

    public function declarations(): Declarations
    {
        return $this->snapshot;
    }
}
