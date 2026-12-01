<?php

declare(strict_types=1);

use Framework\Http\InputError;
use Framework\Routing\Router;
use Framework\Tests\Fixtures\Http\DiagnosticBrokenController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $router->get('/', static fn (): Response => new Response('ok'))->name('home');
    $router->get('/controller', static fn (): never => throw new \RuntimeException('CONTROLLER_PRIVATE_CANARY <script>bad</script>'))->name('controller');
    $router->get('/di', [DiagnosticBrokenController::class, 'index'])->name('di');
    $router->get('/input', static fn (): never => throw new InputError('INPUT_PRIVATE_CANARY'))->name('input');
    $router->get('/prepare', static fn (): Response => new class () extends Response {
        public function prepare(Request $request): static
        {
            throw new \RuntimeException('PREPARE_PRIVATE_CANARY');
        }
    })->name('prepare');
    $router->get('/middleware', static fn (): Response => new Response('unreachable'))
        ->middleware(static fn (): never => throw new \RuntimeException('MIDDLEWARE_PRIVATE_CANARY'))->name('middleware');
    $router->get('/headers', static function (): never {
        header('X-Private: HEADER_PRIVATE_CANARY');
        setcookie('private', 'COOKIE_PRIVATE_CANARY');
        echo 'OUTPUT_PRIVATE_CANARY';
        ob_flush();
        throw new \RuntimeException('CONTROLLER_PRIVATE_CANARY');
    })->name('headers');
    $router->get('/deep', static function (): Response {
        $recurse = static function (int $depth, \Closure $next): void {
            if ($depth === 0) {
                throw new \RuntimeException('DEEP_PRIVATE_CANARY');
            }
            $next($depth - 1, $next);
        };
        $recurse(40, $recurse);
        return new Response('unreachable');
    })->name('deep');
};
