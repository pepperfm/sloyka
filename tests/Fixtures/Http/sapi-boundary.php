<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Core\Registration;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Tests\Fixtures\Core\TestModule;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function DI\value;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

HttpEntrypoint::serve(static function (): Application {
    $path = $_SERVER['REQUEST_URI'] ?? '/';
    if ($path === '/headers-failure' || $path === '/headers-success') {
        header('X-Private-Detail: private-marker');
        setcookie('pending', 'private-value');
    }
    if ($path === '/flush-failure' || $path === '/flush-success') {
        echo 'private output';
        ob_flush();
    }
    if ($path === '/status-success') {
        http_response_code(201);
    }
    if (!str_starts_with($path, '/handler-') && str_ends_with($path, '-failure')) {
        throw new \RuntimeException('private exception');
    }

    return Application::configure(__DIR__)->with(new HttpModule(['localhost']), new TestModule('kernel', ['http'], static function (Registration $r): void {
        $r->define(HttpKernelInterface::class, value(new class () implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                if ($request->getPathInfo() === '/handler-headers-failure') {
                    header('X-Private-Detail: private-marker');
                    setcookie('pending', 'private-value');
                    throw new \RuntimeException('private exception');
                }
                if ($request->getPathInfo() === '/handler-flush-failure') {
                    echo 'private output';
                    ob_flush();
                    throw new \RuntimeException('private exception');
                }

                $response = new Response('normal', 200, ['X-Native-Response' => 'present']);
                $response->headers->setCookie(Cookie::create('native', 'allowed'));

                return $response;
            }
        }));
    }))->build();
});
