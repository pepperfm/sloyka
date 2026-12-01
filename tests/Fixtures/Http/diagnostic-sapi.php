<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\DiagnosticPolicy;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$root = dirname(__DIR__, 3);
$path = $_SERVER['REQUEST_URI'] ?? '';
if (in_array($path, ['/invalid-policy-null', '/invalid-policy-scalar', '/invalid-policy-object', '/invalid-policy-clean'], true)) {
    HttpEntrypoint::serve(
        static function () use ($root, $path): Application {
            if ($path !== '/invalid-policy-clean') {
                throw new \RuntimeException('BOOTSTRAP_PRIVATE_CANARY');
            }

            return Application::configure($root)->with(
                new HttpModule(),
                new RoutingModule(__DIR__ . '/diagnostic-routes.php'),
            )->build();
        },
        // @phpstan-ignore argument.type (Intentionally violate the factory contract at runtime.)
        diagnostics: static function () use ($path): mixed {
            if ($path === '/invalid-policy-clean') {
                return null;
            }
            header('X-Private: CONFIG_PRIVATE_CANARY');
            setcookie('private', 'CONFIG_PRIVATE_CANARY');
            echo 'CONFIG_PRIVATE_CANARY';

            return match ($path) {
                '/invalid-policy-null' => null,
                '/invalid-policy-scalar' => 'CONFIG_PRIVATE_CANARY',
                default => new \stdClass(),
            };
        },
    );

    return;
}

$state = new class () {
    public ?DiagnosticPolicy $policy = null;
};
HttpEntrypoint::serve(
    static function () use ($root, $state): Application {
        if (($_SERVER['REQUEST_URI'] ?? '') === '/bootstrap') {
            throw new \RuntimeException('BOOTSTRAP_PRIVATE_CANARY');
        }

        return Application::configure($root)->with(
            new HttpModule(diagnostics: $state->policy ?? new DiagnosticPolicy()),
            new RoutingModule(__DIR__ . '/diagnostic-routes.php'),
        )->build();
    },
    static function (Request $request, \Closure $next): Response {
        if ($request->getPathInfo() === '/cleanup') {
            $next($request);
            throw new \RuntimeException('CLEANUP_PRIVATE_CANARY');
        }

        return $next($request);
    },
    diagnostics: static function () use ($root, $state): DiagnosticPolicy {
        if (($_SERVER['REQUEST_URI'] ?? '') === '/before-config') {
            throw new \RuntimeException('CONFIG_PRIVATE_CANARY');
        }

        return $state->policy = new DiagnosticPolicy($root, enabled: getenv('SLOYKA_TEST_DEBUG') === '1');
    },
);
