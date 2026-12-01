<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Database\ConnectionLifecycle;
use Framework\Session\SessionBoundary;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/* Keep database cleanup before session commit and cover failures before next(). */
return static function (Application $app, Request $request, \Closure $next): Response {
    $database = $app->get(ConnectionLifecycle::class);
    try {
        return $app->get(SessionBoundary::class)->handle(
            $request,
            static function (Request $current) use ($database, $next): Response {
                try {
                    return $next($current);
                } finally {
                    $database->close();
                }
            },
        );
    } finally {
        $database->close();
    }
};
