<?php

declare(strict_types=1);

namespace Framework\Tests\Unit\Routing;

use Framework\Routing\Router;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function invalidPaths(): iterable
    {
        foreach (['relative', '//bad', '/{_controller}', '/{_route}', '/{_route_params}', '/{id}/{id}', '/{id', '/{id}.json', '/foo?bar', '/foo#bar', '/a\\b'] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidRoutePath(string $path): void
    {
        $router = new Router();
        $router->get($path, static fn () => null)->name('example');
        $this->expectException(InvalidArgumentException::class);
        $router->freeze();
    }

    public function testFreezeKeepsOrderAndDoesNotAutoloadController(): void
    {
        $router = new Router();
        $first = $router->get('/{id}', ['Unknown\Controller', 'show'])->name('one')->where('id', '[0-9]+');
        $router->post('/{id}', static fn () => null)->name('two');
        $registry = $router->freeze();
        self::assertSame(['one', 'two'], array_column($registry->metadata(), 'name'));
        self::assertSame(['Unknown\Controller', 'show'], $registry->get('one')->handler);
        $this->expectException(LogicException::class);
        $first->middleware('Late');
    }

    public function testRouterClosesAfterFreeze(): void
    {
        $router = new Router();
        $router->freeze();
        $this->expectException(LogicException::class);
        $router->get('/', static fn () => null);
    }

    public function testDuplicateName(): void
    {
        $router = new Router();
        $router->get('/a', static fn () => null)->name('same');
        $router->post('/b', static fn () => null)->name('same');
        $this->expectException(InvalidArgumentException::class);
        $router->freeze();
    }

    public function testDuplicateMethodPath(): void
    {
        $router = new Router();
        $router->get('/a', static fn () => null)->name('one');
        $router->get('/a', static fn () => null)->name('two');
        $this->expectException(InvalidArgumentException::class);
        $router->freeze();
    }

    public function testMissingName(): void
    {
        $router = new Router();
        $router->get('/', static fn () => null);
        $this->expectException(InvalidArgumentException::class);
        $router->freeze();
    }

    public function testConstraintOnUnknownParameter(): void
    {
        $router = new Router();
        $router->get('/{id}', static fn () => null)->name('example')->where('missing', '[0-9]+');
        $this->expectException(InvalidArgumentException::class);
        $router->freeze();
    }

    public function testInvalidConstraint(): void
    {
        $router = new Router();
        $router->get('/{id}', static fn () => null)->name('example')->where('id', '[');
        $this->expectException(InvalidArgumentException::class);
        $router->freeze();
    }
}
