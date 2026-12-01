<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Frontend\FrontendModule;
use Sloyka\Frontend\Inertia\InertiaRenderer;
use Sloyka\Frontend\Vite\ViteConfig;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;

$root = dirname(__DIR__);
$origin = getenv('SLOYKA_VITE_ORIGIN');

return Application::configure($root)->with(
    new HttpModule(),
    new RoutingModule($root . '/routes/web.php', resultResolver: InertiaRenderer::class),
    new FrontendModule($root . '/routes/pages.php', new ViteConfig(
        $root . '/public/build',
        entry: 'resources/js/app.ts',
        devOrigin: $origin === false ? null : $origin,
    )),
);
