<?php

declare(strict_types=1);

namespace Example\Tasks;

use Framework\Core\Application;
use Framework\Core\ApplicationBuilder;
use Framework\Database\DatabaseModule;
use Framework\Frontend\FrontendModule;
use Framework\Frontend\ViteConfig;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;
use Framework\Session\SessionConfig;
use Framework\Session\SessionModule;

/** Общая декларативная композиция HTTP и dev tooling, без чтения окружения. */
final class TaskApplication
{
    public static function configure(string $root, ?string $storage = null, ?string $devOrigin = null): ApplicationBuilder
    {
        return Application::configure($root)->with(
            new HttpModule(),
            new DatabaseModule(static fn () => (require $root . '/config/database.php')()),
            new RoutingModule($root . '/routes.php', resultResolver: TaskPageRenderer::class),
            new FrontendModule($root . '/pages.php', new ViteConfig($root . '/public/build', devOrigin: $devOrigin)),
            new SessionModule(new SessionConfig($storage ?? $root . '/storage/sessions', $root . '/public')),
        );
    }
}
