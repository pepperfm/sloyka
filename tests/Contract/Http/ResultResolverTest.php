<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Http;

use Sloyka\Core\Application;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Http\Response\ResultResolverContract;
use Sloyka\Routing\RoutingModule;
use Sloyka\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

use function DI\factory;
use function DI\value;

final readonly class ProbeResultResolver implements ResultResolverContract
{
    public function __construct(private RequestStack $stack)
    {
    }

    public function resolve(Request $request, mixed $result): ?Response
    {
        if ($this->stack->getCurrentRequest() !== $request) {
            throw new \RuntimeException('Request stack mismatch');
        }
        return match ($result) {
            'page' => new Response('resolved'),
            'fail' => throw new \RuntimeException('private failure'),
            default => null,
        };
    }
}

final readonly class UnavailableResultResolver implements ResultResolverContract
{
    public function __construct(private string $missing)
    {
    }

    public function resolve(Request $request, mixed $result): Response
    {
        return new Response($this->missing);
    }
}

final class ResultResolverTest extends TestCase
{
    public function testOptionalLazyNativeViewListener(): void
    {
        $count = 0;
        $responses = [];
        $app = Application::configure(__DIR__)->with(
            new HttpModule(middleware: [static function (Request $request, \Closure $next) use (&$responses): Response {
                $response = $next($request);
                $responses[] = $response;
                return $response;
            }]),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/result-routes.php', resultResolver: ProbeResultResolver::class),
            new TestModule('probe', [], static function (Registration $r) use (&$count): void {
                $r->define(ProbeResultResolver::class, factory(static function (RequestStack $stack) use (&$count): ProbeResultResolver {
                    $count++;
                    return new ProbeResultResolver($stack);
                }));
            }),
        )->build();
        $this->assertSame(['class' => ProbeResultResolver::class], $app->declarations()->metadataFor('routing', 'resultResolver'));
        $entry = $app->get(HttpEntrypoint::class);
        foreach (['/raw' => 200, '/json' => 200, '/short' => 202, '/missing' => 404] as $path => $status) {
            $this->assertSame($status, $entry->handle(Request::create($path))->getStatusCode());
        }
        $this->assertSame(303, $entry->handle(Request::create('/redirect', 'POST'))->getStatusCode());
        $this->assertSame(0, $count);
        $response = $entry->handle(Request::create('/page'));
        $this->assertSame('resolved', $response->getContent());
        $this->assertSame($response, end($responses));
        $this->assertSame(1, $count);
        foreach (['/unknown', '/fail'] as $path) {
            $response = $entry->handle(Request::create($path));
            $this->assertSame(500, $response->getStatusCode());
            $this->assertSame('Internal Server Error', $response->getContent());
            $this->assertNull($app->get(RequestStack::class)->getCurrentRequest());
        }
    }

    public function testWithoutResolverUnknownResultRemainsSafeError(): void
    {
        $app = Application::configure(__DIR__)->with(
            new HttpModule(),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/result-routes.php'),
        )->build();
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('/page'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('Internal Server Error', $response->getContent());
        $this->assertNull($app->get(RequestStack::class)->getCurrentRequest());
    }

    public function testMissingAndInvalidResolverFailLazily(): void
    {
        foreach ([false, true] as $invalidBinding) {
            $app = Application::configure(__DIR__)->with(
                new HttpModule(),
                new RoutingModule(__DIR__ . '/../../Fixtures/Routing/result-routes.php', resultResolver: UnavailableResultResolver::class),
                new TestModule('probe', [], static function (Registration $r) use ($invalidBinding): void {
                    if ($invalidBinding) {
                        $r->define(UnavailableResultResolver::class, value(new \stdClass()));
                    }
                }),
            )->build();
            $entry = $app->get(HttpEntrypoint::class);
            $this->assertSame(200, $entry->handle(Request::create('/raw'))->getStatusCode());
            $response = $entry->handle(Request::create('/page'));
            $this->assertSame(500, $response->getStatusCode());
            $this->assertSame('Internal Server Error', $response->getContent());
            $this->assertNull($app->get(RequestStack::class)->getCurrentRequest());
        }
    }
}
