<?php

declare(strict_types=1);

use Sloyka\Auth\AuthModule;
use Sloyka\Auth\Throttle\LoginThrottleConfig;
use Sloyka\Core\Application;
use Sloyka\Core\ApplicationBuilder;
use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Database\Connection\DatabaseConfig;
use Sloyka\Database\DatabaseModule;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Sloyka\Session\Lifecycle\SessionBoundary;
use Sloyka\Session\Lifecycle\SessionConfig;
use Sloyka\Session\SessionModule;
use Sloyka\Tests\Fixtures\Auth\Provider;
use Sloyka\Tests\Fixtures\Auth\RaceGate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

$required = static function (string $name): string {
    $value = getenv($name);

    return is_string($value) && $value !== '' ? $value : throw new \LogicException('Missing fixture configuration.');
};

require $required('AUTH_FIXTURE_AUTOLOAD');
require_once $required('AUTH_FIXTURE_GUARD');
$app = null;
$bootstrap = static function () use (&$app, $required): Application {
    return $app ??= new ApplicationBuilder(dirname(__DIR__))
        ->with(
            new HttpModule(diagnostics: new DiagnosticPolicy(dirname(__DIR__), enabled: getenv('AUTH_FIXTURE_DEBUG') === '1', renderer: static fn(\Throwable $error): string => get_class($error) . ' at ' . basename($error->getFile()) . ':' . $error->getLine()), trustedProxies: getenv('AUTH_FIXTURE_TRUST_PROXY') === '1' ? ['127.0.0.1'] : []),
            new RoutingModule($required('AUTH_FIXTURE_ROUTES')),
            new SessionModule(new SessionConfig(
                $required('AUTH_FIXTURE_SESSIONS'), __DIR__, cookieName: 'AUTHFIXTURE',
                forceSecure: getenv('AUTH_FIXTURE_SECURE') === '1',
            )),
            new DatabaseModule(static fn(): DatabaseConfig => new DatabaseConfig(
                $required('TASKS_DB_NAME'), $required('TASKS_DB_USER'), $required('TASKS_DB_PASSWORD'),
                socket: $required('TASKS_DB_SOCKET'), port: (int) $required('TASKS_DB_PORT'),
            )),
            new AuthModule(Provider::class, loginRoute: 'login', throttle: new LoginThrottleConfig(
                $required('AUTH_FIXTURE_LIMITS'), __DIR__, addressLimit: 100, loginLimit: 3, windowSeconds: 120,
            )),
        )
        ->build();
};

HttpEntrypoint::serve($bootstrap, static function (Request $request, \Closure $next) use ($bootstrap): Response {
    if ($request->headers->get('X-Fixture-Race') === 'reader') {
        RaceGate::ready('reader');
    }
    $app = $bootstrap();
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
}, diagnostics: static fn(): DiagnosticPolicy => new DiagnosticPolicy(dirname(__DIR__), enabled: getenv('AUTH_FIXTURE_DEBUG') === '1', renderer: static fn(\Throwable $error): string => get_class($error) . ' at ' . basename($error->getFile()) . ':' . $error->getLine()));
