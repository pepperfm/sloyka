<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Http;

use Sloyka\Core\Application;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function DI\value;

final class HttpEntrypointTest extends TestCase
{
    private function entrypoint(?Response $response = null): HttpEntrypoint
    {
        return Application::configure(__DIR__)->with(new HttpModule(['example.test']), new TestModule('kernel', ['http'], static function (Registration $r) use ($response): void {
            $r->define(HttpKernelInterface::class, value(new class ($response) implements HttpKernelInterface {
                public function __construct(private readonly ?Response $response)
                {
                }

                public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
                {
                    return $this->response ?? new Response('native:' . $request->getHost());
                }
            }));
        }))->build()->get(HttpEntrypoint::class);
    }

    #[DataProvider('provideInvalidHostCases')]
    public function testInvalidHost(string $host): void
    {
        $request = Request::create('http://example.test');
        $request->headers->set('Host', $host);
        $response = $this->entrypoint()->handle($request);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('Bad Request', $response->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidHostCases(): iterable
    {
        foreach (['evil.test', 'example.test:0', 'example.test:65536', 'example.test:abc', 'example.test/path', 'example.test,evil.test', ' example.test'] as $host) {
            yield $host => [$host];
        }
    }

    public function testMissingAndRepeatedHostAreRejected(): void
    {
        $request = Request::create('http://example.test');
        $request->headers->remove('Host');
        $this->assertSame(400, $this->entrypoint()->handle($request)->getStatusCode());
        $repeated = Request::create('http://example.test');
        $repeated->headers->set('Host', ['example.test', 'evil.test']);
        $this->assertSame(400, $this->entrypoint()->handle($repeated)->getStatusCode());
    }

    public function testNativeKernelWithoutRoutingAndForwardedHeadersIgnored(): void
    {
        $request = Request::create('http://example.test', server: ['HTTP_X_FORWARDED_HOST' => 'evil.test']);
        $response = $this->entrypoint()->handle($request);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('native:example.test', $response->getContent());
    }

    public function testPreparedBoundaryReceivesPreparedHeadResponseExactlyOnce(): void
    {
        $page = new class ('body') extends Response {
            public int $preparations = 0;

            public function prepare(Request $request): static
            {
                $this->preparations++;

                return parent::prepare($request);
            }
        };
        $response = $this->entrypoint($page)->handle(Request::create('http://example.test', 'HEAD'), static function (Request $request, \Closure $next) use ($page): Response {
            self::assertSame(0, $page->preparations);
            $prepared = $next($request);
            self::assertSame($page, $prepared);
            self::assertSame(1, $page->preparations);
            self::assertSame('', $prepared->getContent());
            $prepared->headers->set('X-Finalized', 'yes');

            return $prepared;
        });
        $this->assertSame($page, $response);
        $this->assertSame(1, $page->preparations);
        $this->assertSame('yes', $response->headers->get('X-Finalized'));
    }

    public function testPreparedBoundaryUnwindsOnPreparationFailure(): void
    {
        $page = new class extends Response {
            public function prepare(Request $request): static
            {
                throw new \RuntimeException('private preparation exception');
            }
        };
        $finalized = false;
        $cleaned = false;
        $response = $this->entrypoint($page)->handle(Request::create('http://example.test'), static function (Request $request, \Closure $next) use (&$finalized, &$cleaned): Response {
            try {
                $prepared = $next($request);
                $finalized = true;

                return $prepared;
            } finally {
                $cleaned = true;
            }
        });
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('Internal Server Error', $response->getContent());
        $this->assertFalse($finalized);
        $this->assertTrue($cleaned);
    }

    public function testPreparedBoundaryRejectsSkippedOrReplacedResponse(): void
    {
        $entrypoint = $this->entrypoint();
        $request = Request::create('http://example.test');
        $this->assertSame(500, $entrypoint->handle($request, static fn(): Response => new Response())->getStatusCode());
        $this->assertSame(500, $entrypoint->handle($request, static function (Request $current, \Closure $next): Response {
            $next($current);

            return new Response();
        })->getStatusCode());
        $this->assertSame(500, $entrypoint->handle($request, static function (Request $current, \Closure $next): Response {
            $next($current);

            return $next($current);
        })->getStatusCode());
        $this->assertSame(500, $entrypoint->handle($request, static fn(Request $current, \Closure $next): Response => $next(clone $current))->getStatusCode());
        $this->assertSame(500, $entrypoint->handle($request, static function (Request $current, \Closure $next): Response {
            $response = $next($current);
            $response->setContent('unprepared body');

            return $response;
        })->getStatusCode());
        $this->assertSame(500, $entrypoint->handle($request, static function (Request $current, \Closure $next): Response {
            $response = $next($current);
            $response->setStatusCode(204);

            return $response;
        })->getStatusCode());
    }

    public function testInvalidHostDoesNotEnterPreparedBoundary(): void
    {
        $entered = false;
        $response = $this->entrypoint()->handle(Request::create('http://evil.test'), static function (Request $request, \Closure $next) use (&$entered): Response {
            $entered = true;

            return $next($request);
        });
        $this->assertSame(400, $response->getStatusCode());
        $this->assertFalse($entered);
    }

    public function testServeCatchesBootstrapFailureWithoutLeakingOutput(): void
    {
        $this->expectOutputString('Internal Server Error');
        HttpEntrypoint::serve(static function (): Application {
            echo 'private output';
            throw new \RuntimeException('private exception');
        });
    }

    public function testServeDoesNotLeakFlushedOutput(): void
    {
        $this->expectOutputString('Internal Server Error');
        HttpEntrypoint::serve(static function (): Application {
            echo 'private output';
            ob_flush();
            throw new \RuntimeException('private exception');
        });
    }

    public function testServeCatchesMissingKernelBinding(): void
    {
        $this->expectOutputString('Internal Server Error');
        HttpEntrypoint::serve(static fn(): Application => Application::configure(__DIR__)->with(new HttpModule())->build());
    }
}
