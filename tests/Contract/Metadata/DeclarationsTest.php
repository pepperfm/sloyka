<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Metadata;

use Sloyka\Core\Application;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\HttpModule;
use Sloyka\Http\Transport\HostPolicy;
use Sloyka\Http\Middleware\MiddlewareContract;
use Sloyka\Http\Middleware\MiddlewarePipeline;
use Sloyka\Routing\Dispatch\ArgumentValueResolver;
use Sloyka\Routing\Dispatch\ControllerResolver;
use Sloyka\Routing\Routes\RouteRegistry;
use Symfony\Component\HttpKernel\HttpKernel;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Routing\Dispatch\RoutingKernel;
use Sloyka\Routing\Url\UrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Sloyka\Routing\RoutingModule;
use Sloyka\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function DI\factory;
use function DI\value;

final class OriginalMiddleware implements MiddlewareContract
{
    public function handle(Request $request, \Closure $next): Response
    {
        return new Response('original', 403);
    }
}

final class ReplacementMiddleware implements MiddlewareContract
{
    public function handle(Request $request, \Closure $next): Response
    {
        return new Response('replacement');
    }
}

final class DeclarationsTest extends TestCase
{
    public function testReadOnlySnapshotDoesNotLoadControllersOrResolveFactories(): void
    {
        $calls = 0;
        $autoloads = [];
        $autoload = static function (string $class) use (&$autoloads): void {
            if (str_starts_with($class, 'NotLoaded\\')) {
                $autoloads[] = $class;
            }
        };
        spl_autoload_register($autoload);
        try {
            $secret = 'global-private-secret';
            $builder = Application::configure(__DIR__)->with(
                new RoutingModule(__DIR__ . '/../../Fixtures/Routing/metadata-routes.php'),
                new HttpModule(['example.test'], middleware: [
                    'NotLoaded\GlobalMiddleware',
                    static fn(Request $request, \Closure $next): Response => new Response($secret),
                ]),
                new TestModule('services', [], static function (Registration $r) use (&$calls): void {
                    $r->define('private.service', factory(static function () use (&$calls): object {
                        $calls++;

                        return new \stdClass();
                    }));
                    $r->define('private.config', value('definition-private-secret'));
                }),
            )->override('private.config', 'services', value('override-private-secret'));

            $snapshot = $builder->declare();
            $this->assertSame(['http', 'routing', 'services'], array_column($snapshot->modules, 'id'));
            $this->assertSame(['http'], $snapshot->modules[1]['dependencies']);
            $this->assertContains(['id' => 'private.config', 'owner' => '@user', 'overrides' => 'services'], $snapshot->bindings);
            $this->assertSame(['NotLoaded\GlobalMiddleware', 'closure'], $snapshot->metadataFor('http', 'middleware'));
            $routes = $snapshot->metadataFor('routing', 'routes');
            $this->assertSame([
                'name' => 'report.show',
                'method' => 'GET',
                'path' => '/report/{id}',
                'handler' => ['NotLoaded\ReportController', 'show'],
                'constraints' => ['id' => '[0-9]+'],
                'parameters' => ['id'],
                'middleware' => ['NotLoaded\FirstMiddleware', 'NotLoaded\SecondMiddleware'],
            ], $routes[0]);
            $this->assertSame('closure', $routes[1]['handler']);
            $this->assertSame(['closure'], $routes[1]['middleware']);
            $encoded = json_encode($snapshot, JSON_THROW_ON_ERROR);
            foreach (['captured-private-secret', 'global-private-secret', 'definition-private-secret', 'override-private-secret'] as $value) {
                $this->assertStringNotContainsString($value, $encoded);
            }

            $app = $builder->build();
            $this->assertSame($snapshot, $app->declarations());
            $this->assertSame($encoded, json_encode($app->declarations(), JSON_THROW_ON_ERROR));
            $this->assertSame(0, $calls);
            $this->assertSame([], $autoloads);
        } finally {
            spl_autoload_unregister($autoload);
        }
    }

    public function testGlobalMiddlewareDeclarationCannotDivergeByReplacingEntrypoint(): void
    {
        $builder = Application::configure(__DIR__)->with(new HttpModule())
            ->override(HttpEntrypoint::class, 'http', value('replacement'));
        $this->expectException(\LogicException::class);
        $builder->declare();
    }

    public function testGlobalMiddlewareReferencesCannotChangeFrozenPipeline(): void
    {
        $middleware = static fn(Request $request, \Closure $next): Response => new Response('original', 403);
        $builder = Application::configure(__DIR__)->with(
            new HttpModule(['example.test'], middleware: [&$middleware]),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/metadata-routes.php'),
        );
        $snapshot = $builder->declare();
        $middleware = static fn(Request $request, \Closure $next): Response => new Response('replacement');

        $app = $builder->build();
        $this->assertSame(['closure'], $snapshot->metadataFor('http', 'middleware'));
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/'));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('original', $response->getContent());
    }

    public function testGlobalMiddlewareClassReferencesCannotChangeFrozenPipeline(): void
    {
        $middleware = OriginalMiddleware::class;
        $builder = Application::configure(__DIR__)->with(
            new HttpModule(['example.test'], middleware: [&$middleware]),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/metadata-routes.php'),
        );
        $snapshot = $builder->declare();
        $middleware = ReplacementMiddleware::class;

        $app = $builder->build();
        $this->assertSame([OriginalMiddleware::class], $snapshot->metadataFor('http', 'middleware'));
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/'));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('original', $response->getContent());
    }

    public function testApplicationMiddlewareBindingCanStillBeOverridden(): void
    {
        $builder = Application::configure(__DIR__)->with(
            new HttpModule(['example.test'], middleware: [OriginalMiddleware::class]),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/metadata-routes.php'),
            new TestModule('services', [], static function (Registration $r): void {
                $r->define(OriginalMiddleware::class, value(new OriginalMiddleware()));
            }),
        )->override(OriginalMiddleware::class, 'services', value(new ReplacementMiddleware()));
        $app = $builder->build();
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('replacement', $response->getContent());
    }

    #[DataProvider('structuralBindings')]
    public function testStructuralRoutingBindingsCannotBeOverridden(string $binding, string $owner): void
    {
        $builder = Application::configure(__DIR__)->with(
            new HttpModule(),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/metadata-routes.php'),
        )->override($binding, $owner, value('replacement'));

        $this->expectException(\LogicException::class);
        $builder->declare();
    }

    #[DataProvider('structuralBindings')]
    public function testStructuralBindingsCannotBeOverriddenByDependentModule(string $binding, string $owner): void
    {
        $builder = Application::configure(__DIR__)->with(
            new HttpModule(),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/metadata-routes.php'),
            new TestModule('replacement', [$owner], static function (Registration $r) use ($binding, $owner): void {
                $r->override($binding, $owner, value('replacement'));
            }),
        );
        $this->expectException(\LogicException::class);
        $builder->declare();
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function structuralBindings(): iterable
    {
        yield 'host policy' => [HostPolicy::class, 'http'];
        yield 'middleware pipeline' => [MiddlewarePipeline::class, 'http'];
        yield 'entrypoint' => [HttpEntrypoint::class, 'http'];
        yield 'route registry' => [RouteRegistry::class, 'routing'];
        yield 'argument resolver' => [ArgumentValueResolver::class, 'routing'];
        yield 'controller resolver' => [ControllerResolver::class, 'routing'];
        yield 'native kernel' => [HttpKernel::class, 'routing'];
        yield 'routing kernel' => [RoutingKernel::class, 'routing'];
        yield 'native kernel alias' => [HttpKernelInterface::class, 'routing'];
        yield 'url generator' => [UrlGenerator::class, 'routing'];
    }
}
