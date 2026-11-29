<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;
use Framework\Session\SessionBoundary;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__) . '/vendor/autoload.php';

$bootstrap = static function (): Application {
    /** @var Application|null $app */
    static $app = null;

    return $app ??= require dirname(__DIR__) . '/bootstrap.php';
};
HttpEntrypoint::serve(
    $bootstrap,
    static fn (Request $request, Closure $next): Response => $bootstrap()->get(SessionBoundary::class)->handle($request, $next),
);
