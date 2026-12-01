<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Http;

use Sloyka\Core\Application;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Sloyka\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

use function DI\factory;

final readonly class OperationIdentity
{
    public function __construct(public string $value)
    {
    }
}

final readonly class LifecycleController
{
    public function __construct(public OperationIdentity $identity)
    {
    }

    public function show(): Response
    {
        return new Response($this->identity->value);
    }

    public function fail(): Response
    {
        throw new \RuntimeException('private:' . $this->identity->value);
    }
}

final class LifecycleTest extends TestCase
{
    public function testFreshGraphsAndOwnedResourceCleanup(): void
    {
        $graphs = [];
        $controllers = [];
        $resources = [];
        $requests = [];
        foreach (['A', 'B', 'failure', 'cleanup', 'C'] as $identity) {
            $middleware = static function (Request $request, \Closure $next) use (&$resources, $identity): Response {
                $resource = tmpfile();
                if ($resource === false) {
                    throw new \RuntimeException('Cannot open test resource.');
                }
                $resources[] = $resource;
                try {
                    fwrite($resource, $identity);
                    $request->attributes->set('identity', $identity);

                    return $next($request);
                } finally {
                    fclose($resource);
                    if ($identity === 'cleanup') {
                        throw new \RuntimeException('private cleanup failure');
                    }
                }
            };
            $app = Application::configure(__DIR__)->with(
                new HttpModule(['example.test'], middleware: [$middleware]),
                new RoutingModule(__DIR__ . '/../../Fixtures/Routing/lifecycle-routes.php'),
                new TestModule('operation', [], static function (Registration $r) use ($identity): void {
                    $r->define(OperationIdentity::class, factory(static fn(): OperationIdentity => new OperationIdentity($identity)));
                }),
            )->build();

            $graphs[] = $app;
            $request = Request::create('https://example.test/' . ($identity === 'failure' ? 'failure' : 'identity'));
            $requests[] = $request;
            $response = $app->get(HttpEntrypoint::class)->handle($request);
            $controller = $app->get(LifecycleController::class);
            foreach ($controllers as $previous) {
                $this->assertNotSame($previous, $controller);
                $this->assertNotSame($previous->identity, $controller->identity);
            }
            $controllers[] = $controller;
            $failed = in_array($identity, ['failure', 'cleanup'], true);
            $this->assertSame($failed ? 500 : 200, $response->getStatusCode());
            $this->assertSame($failed ? 'Internal Server Error' : $identity, $response->getContent());
            $this->assertSame($identity, $controller->identity->value);
            $this->assertSame($identity, $request->attributes->get('identity'));
            $this->assertNull($app->get(RequestStack::class)->getCurrentRequest());
            $this->assertCount(count($graphs), $resources);
            $this->assertFalse(is_resource(end($resources)));
        }

        $this->assertCount(5, $graphs);
        $this->assertCount(5, $resources);
        $this->assertCount(5, $requests);
        foreach ($resources as $resource) {
            $this->assertFalse(is_resource($resource));
        }
    }
}
