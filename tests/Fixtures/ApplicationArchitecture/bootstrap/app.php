<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Frontend\FrontendModule;
use Framework\Frontend\InertiaRenderer;
use Framework\Frontend\ViteConfig;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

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
