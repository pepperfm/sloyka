<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Http;

use Sloyka\Core\Application;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Http\Middleware\MiddlewareContract;
use Sloyka\Routing\RoutingModule;
use Sloyka\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

use function DI\value;

final class PipelineTrace
{
    /**
     * @var list<string>
     */
    public array $events = [];

    /**
     * @var \Closure(Request): Response|null
     */
    public ?\Closure $savedNext = null;
}

final readonly class PipelineController
{
    public function __construct(private PipelineTrace $trace)
    {
        $trace->events[] = 'controller.new';
    }

    public function show(int $id, Request $request, RequestStack $stack): Response
    {
        if ($stack->getCurrentRequest() !== $request) {
            throw new \LogicException('Request stack not active.');
        }
        $this->trace->events[] = 'handler';

        return new Response((string) $id);
    }

    public function fail(): Response
    {
        $this->trace->events[] = 'handler.failure';
        throw new \RuntimeException('private handler detail');
    }
}

final readonly class RouteTraceMiddleware implements MiddlewareContract
{
    public function __construct(private PipelineTrace $trace, private RequestStack $stack)
    {
        $trace->events[] = 'route.new';
    }

    public function handle(Request $request, \Closure $next): Response
    {
        if ($this->stack->getCurrentRequest() !== null || !$request->attributes->has('_route')) {
            throw new \LogicException('Wrong route middleware stage.');
        }
        $this->trace->events[] = 'route.in';
        try {
            $response = $next($request);
            $this->trace->events[] = 'route.out';
            $response->headers->set('X-Route', 'yes');
            $response->setContent('route:' . $response->getContent());

            return $response;
        } finally {
            $this->trace->events[] = 'route.finally';
        }
    }
}

final readonly class LateMiddleware implements MiddlewareContract
{
    public function __construct(PipelineTrace $trace)
    {
        $trace->events[] = 'late.new';
    }

    public function handle(Request $request, \Closure $next): Response
    {
        return $next($request);
    }
}

final class MiddlewareTest extends TestCase
{
    /**
     * @param list<\Closure|string> $middleware
     */
    private function app(PipelineTrace $trace, array $middleware): Application
    {
        return Application::configure(__DIR__)->with(
            new HttpModule(['example.test'], middleware: $middleware),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/middleware-routes.php'),
            new TestModule('trace', [], static function (Registration $r) use ($trace): void {
                $r->define(PipelineTrace::class, value($trace));
            }),
        )->build();
    }

    /**
     * @return \Closure(Request, \Closure(Request): Response): Response
     */
    private function globalTrace(PipelineTrace $trace): \Closure
    {
        return static function (Request $request, \Closure $next) use ($trace): Response {
            $trace->events[] = 'global.in';
            if ($request->attributes->has('_route')) {
                throw new \LogicException('Matching ran too early.');
            }
            try {
                $response = $next($request);
                $trace->events[] = 'global.out';
                $response->headers->set('X-Global', 'yes');

                return $response;
            } finally {
                $trace->events[] = 'global.finally';
            }
        };
    }

    public function testGlobalMiddlewareSurroundsMatchingAndResponse(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [$this->globalTrace($trace)]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/missing'));
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('yes', $response->headers->get('X-Global'));
        $this->assertSame(['global.in', 'global.out', 'global.finally'], $trace->events);
    }

    public function testNestedOrderAndNativeStack(): void
    {
        $trace = new PipelineTrace();
        $inner = static function (Request $request, \Closure $next) use ($trace): Response {
            $trace->events[] = 'inner.in';
            try {
                $response = $next($request);
                $trace->events[] = 'inner.out';
                $response->setContent('inner:' . $response->getContent());

                return $response;
            } finally {
                $trace->events[] = 'inner.finally';
            }
        };
        $app = $this->app($trace, [$this->globalTrace($trace), $inner]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/ok/7'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('inner:route:7', $response->getContent());
        $this->assertSame('yes', $response->headers->get('X-Route'));
        $this->assertSame('yes', $response->headers->get('X-Global'));
        $this->assertSame(['global.in', 'inner.in', 'route.new', 'route.in', 'controller.new', 'handler', 'route.out', 'route.finally', 'inner.out', 'inner.finally', 'global.out', 'global.finally'], $trace->events);
        $this->assertNull($app->get(RequestStack::class)->getCurrentRequest());
    }

    public function testGlobalShortCircuitDoesNotConstructDownstream(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [static fn(Request $request, \Closure $next): Response => new Response('stop', 403), LateMiddleware::class]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/ok/7'));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame([], $trace->events);
    }

    public function testRouteShortCircuitDoesNotConstructDownstream(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [$this->globalTrace($trace)]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/short'));
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['global.in', 'global.out', 'global.finally'], $trace->events);
    }

    public function testKernelErrorIsResponseInsideMiddleware(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [$this->globalTrace($trace)]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/error'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('route:Internal Server Error', $response->getContent());
        $this->assertSame('yes', $response->headers->get('X-Global'));
        $this->assertSame(['global.in', 'route.new', 'route.in', 'controller.new', 'handler.failure', 'route.out', 'route.finally', 'global.out', 'global.finally'], $trace->events);
    }

    public function testThrownMiddlewareUnwindsWithoutPostProcessing(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [$this->globalTrace($trace)]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/route-error'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('Internal Server Error', $response->getContent());
        $this->assertNull($response->headers->get('X-Global'));
        $this->assertSame(['global.in', 'global.finally'], $trace->events);
    }

    public function testSecondNextIsRejectedWithoutSecondHandlerInvocation(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [static function (Request $request, \Closure $next): Response {
            $next($request);

            return $next($request);
        }]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/ok/7'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertCount(1, array_filter($trace->events, static fn(string $event): bool => $event === 'handler'));
    }

    public function testReplacementRequestIsRejected(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [static fn(Request $request, \Closure $next): Response => $next(clone $request)]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/ok/7'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame([], $trace->events);
    }

    public function testDeferredNextIsRejectedAfterReturn(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [static function (Request $request, \Closure $next) use ($trace): Response {
            $trace->savedNext = $next;

            return new Response('short');
        }]);
        $request = Request::create('https://example.test/ok/7');
        $this->assertSame(200, $app->get(HttpEntrypoint::class)->handle($request)->getStatusCode());
        $this->assertNotNull($trace->savedNext);
        $this->assertSame([], $trace->events);
        $this->expectException(\LogicException::class);
        ($trace->savedNext)($request);
    }

    public function testRouteMetadataCannotReplaceController(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, []);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/spoof/7'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('7', $response->getContent());
        $this->assertSame(['controller.new', 'handler'], $trace->events);
    }

    public function testInputErrorAndMethodNotAllowedReturnThroughPipeline(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [$this->globalTrace($trace)]);
        $entrypoint = $app->get(HttpEntrypoint::class);
        $response = $entrypoint->handle(Request::create('https://example.test/input/no'));
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('route:Bad Request', $response->getContent());
        $this->assertSame('yes', $response->headers->get('X-Route'));

        $trace->events = [];
        $response = $entrypoint->handle(Request::create('https://example.test/ok/7', 'POST'));
        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame('GET, HEAD', $response->headers->get('Allow'));
        $this->assertSame('yes', $response->headers->get('X-Global'));
        $this->assertSame(['global.in', 'global.out', 'global.finally'], $trace->events);
    }

    public function testUntrustedExceptionStatusAndHeadersAreNotUsed(): void
    {
        $app = $this->app(new PipelineTrace(), []);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/http-exception'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('Internal Server Error', $response->getContent());
        $this->assertNull($response->headers->get('X-Private'));
    }

    public function testDeferredResponsesRejectedWithoutRunningCallback(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, []);
        $entrypoint = $app->get(HttpEntrypoint::class);
        foreach (['/stream', '/binary'] as $path) {
            $response = $entrypoint->handle(Request::create('https://example.test' . $path));
            $this->assertSame(500, $response->getStatusCode());
            $this->assertSame('Internal Server Error', $response->getContent());
        }
        $this->assertSame([], $trace->events);
    }

    public function testPostProcessingExceptionUnwindsFinally(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [$this->globalTrace($trace), static function (Request $request, \Closure $next) use ($trace): Response {
            try {
                $next($request);
                throw new \RuntimeException('private post-processing exception');
            } finally {
                $trace->events[] = 'post.finally';
            }
        }]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/ok/7'));
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('Internal Server Error', $response->getContent());
        $this->assertNull($response->headers->get('X-Global'));
        $this->assertSame(['global.in', 'route.new', 'route.in', 'controller.new', 'handler', 'route.out', 'route.finally', 'post.finally', 'global.finally'], $trace->events);
    }

    public function testHeadPreparedAfterMiddleware(): void
    {
        $app = $this->app(new PipelineTrace(), []);
        $entrypoint = $app->get(HttpEntrypoint::class);
        foreach (['/ok/7' => 200, '/short' => 403, '/error' => 500, '/route-error' => 500, '/missing' => 404] as $path => $status) {
            $response = $entrypoint->handle(Request::create('https://example.test' . $path, 'HEAD'));
            $this->assertSame($status, $response->getStatusCode());
            $this->assertSame('', $response->getContent());
        }
    }

    public function testMethodOverrideRejectedBeforeMiddleware(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [$this->globalTrace($trace)]);
        $entrypoint = $app->get(HttpEntrypoint::class);
        foreach (['DELETE', 'BAD!', 'GET'] as $override) {
            $response = $entrypoint->handle(Request::create('https://example.test/ok/7', 'POST', server: ['HTTP_X_HTTP_METHOD_OVERRIDE' => $override]));
            $this->assertSame(400, $response->getStatusCode());
            $this->assertSame('Bad Request', $response->getContent());
        }
        $this->assertSame([], $trace->events);
    }

    public function testInvalidGlobalMiddlewareConfigurationRejectedDuringDeclaration(): void
    {
        $builder = Application::configure(__DIR__)->with(new HttpModule(middleware: ['']));
        $this->expectException(\InvalidArgumentException::class);
        $builder->declare();
    }

    public function testClassMiddlewareResolvedLazily(): void
    {
        $trace = new PipelineTrace();
        $app = $this->app($trace, [LateMiddleware::class]);
        self::assertTraceEmpty($trace);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/ok/7'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('late.new', $trace->events[0]);
    }

    private static function assertTraceEmpty(PipelineTrace $trace): void
    {
        self::assertSame([], $trace->events);
    }

    public function testOriginalHeadMethodSurvivesMiddlewareMutation(): void
    {
        $app = $this->app(new PipelineTrace(), [static function (Request $request, \Closure $next): Response {
            $request->setMethod('GET');

            return $next($request);
        }]);
        $entrypoint = $app->get(HttpEntrypoint::class);
        foreach (['/ok/7' => 200, '/short' => 403, '/error' => 500, '/route-error' => 500, '/missing' => 404] as $path => $status) {
            $response = $entrypoint->handle(Request::create('https://example.test' . $path, 'HEAD'));
            $this->assertSame($status, $response->getStatusCode());
            $this->assertSame('', $response->getContent());
        }
    }

    public function testOriginalGetMethodSurvivesPostProcessingMutation(): void
    {
        $app = $this->app(new PipelineTrace(), [static function (Request $request, \Closure $next): Response {
            $response = $next($request);
            $request->setMethod('HEAD');

            return $response;
        }]);
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create('https://example.test/ok/7'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('route:7', $response->getContent());
    }
}
