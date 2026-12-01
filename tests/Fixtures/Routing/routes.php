<?php

declare(strict_types=1);

use Sloyka\Http\Request as SloykaRequest;
use Sloyka\Routing\Router;
use Sloyka\Tests\Integration\Routing\ExampleController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $router->get('/items/{id}', [ExampleController::class, 'show'])->name('items.show')->where('id', '[0-9]+');
    $router->post('/items/{id}', static fn(int $id): Response => new Response((string) $id, 201))->name('items.create')->where('id', '[0-9]+');
    $router->get('/integer/{id}', static fn(int $id): Response => new Response((string) $id))->name('integer');
    $router->get('/words/{word}', static fn(string $word): Response => new Response($word))->name('words');
    $router->get('/priority/{id}', static fn(Request $request, int $id, string $extra): JsonResponse => new JsonResponse([
        'id' => $id,
        'extra' => $extra,
        'attribute' => $request->attributes->get('custom'),
    ]))->name('priority');
    $router->get('/missing-arg', static fn(string $id): Response => new Response($id))->name('missing.arg');
    $router->get('/missing-controller', ['Sloyka\Tests\Integration\Routing\MissingController', 'show'])->name('missing.controller');
    $router->get('/missing-method', [ExampleController::class, 'missing'])->name('missing.method');
    $router->get('/bad-result', static fn(): string => 'private-result')->name('bad.result');
    $router->get('/failure', static function (): Response {
        throw new \RuntimeException('private-detail');
    })->name('failure');
    $router->get('/stream', static fn(): Response => new \Symfony\Component\HttpFoundation\StreamedResponse(static fn() => print 'private-stream'))->name('stream');
    $router->get('/default', static fn(string $name = 'default'): Response => new Response($name))->name('default');
    $router->get('/defaults', static fn(bool $flag = true, float $ratio = 1.5, array $items = [], ?string $optional = null): Response => new JsonResponse([$flag, $ratio, $items, $optional]))->name('defaults');
    $router->get('/request/{request}', static fn(Request $request): Response => new Response($request->getPathInfo()))->name('request');
    $router->get('/unsupported', static fn(mixed $value = null): Response => new JsonResponse($value))->name('unsupported');
    $router->get('/type-error', static function (): Response {
        throw new \TypeError('private type error');
    })->name('type.error');
    $router->get('/variadic', static fn(string ...$names): Response => new Response(implode(',', $names)))->name('variadic');
    $router->get('/overlap/{word}', static fn(string $word): Response => new Response('dynamic:' . $word))->name('overlap.dynamic');
    $router->get('/overlap/static', static fn(): Response => new Response('static'))->name('overlap.static');
    $router->get('/upper/{id}', static fn(string $id): Response => new Response($id))->where('id', '[A-Z]+')->name('upper');
    $router->get('/protected', static fn(): Response => new Response('not allowed yet'))->name('protected')->middleware(static fn(): Response => new Response('Forbidden', 403));
    $router->post('/request-input/{request}', static fn(SloykaRequest $request, Request $native): JsonResponse => new JsonResponse([
        'same' => $request->native() === $native,
        'body' => $request->input('name'),
        'query' => $request->query()->input('name'),
        'key' => request()->int('key'),
        'type' => gettype(request()->int('key')),
    ]))->name('request.input');
};
