<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Http;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class Routes
{
    public static function build(): RouteCollection
    {
        $routes = new RouteCollection();
        self::add($routes, 'health', '/health', 'GET', static fn (Effects $effects): Response => self::answer($effects, 'ok'));
        self::add($routes, 'hello.static', '/hello/static', 'GET', static fn (Effects $effects): Response => self::answer($effects, 'static'));
        self::add($routes, 'hello', '/hello/{name}', 'GET', static fn (string $name, Effects $effects): Response => self::answer($effects, $name));
        self::add($routes, 'number', '/number/{id}', 'GET', [Controller::class, 'show'], ['id' => '[0-9]+']);
        self::add($routes, 'loose', '/loose/{id}', 'GET', [Controller::class, 'show']);
        self::add($routes, 'request', '/request/{request}', 'GET', static fn (\Symfony\Component\HttpFoundation\Request $request, Effects $effects): Response => self::answer($effects, $request->getPathInfo()));
        self::add($routes, 'resolved.id', '/resolved-id', 'GET', static fn (int $id, Effects $effects): Response => self::answer($effects, (string) $id));
        foreach (['number','loose','resolved.id'] as $name) {
            $routes->get($name)?->setDefault('_fixture_allow_id_resolver', true);
        }
        self::add($routes, 'tasks', '/tasks', 'POST', static fn (Effects $effects): Response => self::answer($effects, 'created', 201));
        self::add($routes, 'missing.arg', '/missing-arg', 'GET', static fn (int $id): Response => new Response((string) $id));
        self::add($routes, 'page', '/page', 'GET', [Controller::class, 'page']);
        self::add($routes, 'bad.return', '/bad-return', 'GET', [Controller::class, 'badReturn']);
        self::add($routes, 'fails', '/fails', 'GET', [Controller::class, 'fails']);
        self::add($routes, 'type.failure', '/type-failure', 'GET', [Controller::class, 'typeFailure']);
        self::add($routes, 'short', '/short', 'GET', [Controller::class, 'fails']);
        self::add($routes, 'middleware.failure', '/middleware-failure', 'GET', [Controller::class, 'fails']);
        return $routes;
    }

    /** @param \Closure|array{class-string,string} $handler
     * @param array<string,string> $requirements
     */
    public static function add(RouteCollection $routes, string $name, string $path, string $method, \Closure|array $handler, array $requirements = []): void
    {
        if ($routes->get($name) !== null) {
            throw new \LogicException('Duplicate route name: '.$name);
        }
        foreach ($routes as $existing) {
            if ($existing->getPath() === $path && in_array($method, $existing->getMethods(), true)) {
                throw new \LogicException('Duplicate method/path');
            }
        }
        $routes->add($name, new Route($path, ['_controller' => $handler], $requirements, methods: [$method]));
    }

    private static function answer(Effects $effects, string $body, int $status = 200): Response
    {
        $effects->mark('handler');
        return new Response($body, $status);
    }
}
