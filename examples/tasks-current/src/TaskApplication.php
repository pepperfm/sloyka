<?php

declare(strict_types=1);

namespace Example\Tasks;

use Sloyka\Core\Application;
use Sloyka\Core\ApplicationBuilder;
use Sloyka\Database\DatabaseModule;
use Sloyka\Frontend\FrontendModule;
use Sloyka\Frontend\ViteConfig;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Sloyka\Session\SessionConfig;
use Sloyka\Session\SessionModule;

/* Общая декларативная композиция HTTP и dev tooling, без чтения окружения. */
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
