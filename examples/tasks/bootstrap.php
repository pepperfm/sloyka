<?php

declare(strict_types=1);

use Example\Tasks\TaskPageRenderer;
use Framework\Core\Application;
use Framework\Frontend\FrontendModule;
use Framework\Frontend\ViteConfig;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;
use Framework\Session\SessionConfig;
use Framework\Session\SessionModule;

$storage = getenv('TASKS_SESSION_DIR');
$dev = getenv('TASKS_VITE_ORIGIN');

return Application::configure(__DIR__)->with(
    new HttpModule(),
    new RoutingModule(__DIR__ . '/routes.php', resultResolver: TaskPageRenderer::class),
    new FrontendModule(__DIR__ . '/pages.php', new ViteConfig(__DIR__ . '/public/build', devOrigin: $dev === false ? null : $dev)),
    new SessionModule(new SessionConfig($storage === false ? __DIR__ . '/storage/sessions' : $storage, __DIR__ . '/public')),
)->build();
