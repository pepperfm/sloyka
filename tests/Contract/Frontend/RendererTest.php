<?php

declare(strict_types=1);

namespace Framework\Tests\Contract\Frontend;

use Closure;
use Framework\Core\Application;
use Framework\Frontend\FrontendModule;
use Framework\Frontend\InertiaRenderer;
use Framework\Frontend\PageRegistry;
use Framework\Frontend\PageRedirect;
use Framework\Frontend\ViteResolver;
use Framework\Frontend\ViteConfig;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Http\RequestTransport;
use Framework\Routing\RoutingModule;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function DI\value;

final class RendererTest extends TestCase
{
    private function application(ViteConfig $config): Application
    {
        return Application::configure(__DIR__)->with(
            new HttpModule(),
            new RoutingModule(__DIR__ . '/../../Fixtures/Frontend/routes.php', resultResolver: InertiaRenderer::class),
            new FrontendModule(__DIR__ . '/../../Fixtures/Frontend/pages.php', $config),
        )->build();
    }

    public function testNativePageProtocol(): void
    {
        $entry = $this->application(new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173'))->get(HttpEntrypoint::class);
        $html = $entry->handle(Request::create('/tasks?filter=all'));
        self::assertSame(200, $html->getStatusCode());
        self::assertSame('text/html; charset=UTF-8', $html->headers->get('Content-Type'));
        self::assertContains('X-Inertia', $html->getVary());
        self::assertTrue($html->headers->hasCacheControlDirective('no-store'));
        $body = (string) $html->getContent();
        self::assertStringNotContainsString('</script><img', $body);
        self::assertStringContainsString('http://127.0.0.1:45173/build/@vite/client', $body);
        self::assertSame(1, preg_match('~<script type="application/json" data-page="app">(.*?)</script>~s', $body, $matches));
        $server = ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev'];
        $json = $entry->handle(Request::create('/tasks?filter=all', server: $server));
        self::assertSame('true', $json->headers->get('X-Inertia'));
        self::assertSame('application/json', $json->headers->get('Content-Type'));
        self::assertSame($matches[1] ?? throw new \LogicException('Missing initial page JSON.'), $json->getContent());
        self::assertStringContainsString('"tasks":[]', (string) $json->getContent());
        self::assertStringContainsString('"errors":{}', (string) $json->getContent());
        foreach (['stale', ''] as $version) {
            $mismatch = $entry->handle(Request::create('/tasks?filter=all', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => $version]));
            self::assertSame(409, $mismatch->getStatusCode());
            self::assertSame('http://localhost/tasks?filter=all', $mismatch->headers->get('X-Inertia-Location'));
            self::assertFalse($mismatch->headers->has('X-Inertia'));
            self::assertSame('', $mismatch->getContent());
        }
        self::assertSame('', $entry->handle(Request::create('/tasks', 'HEAD', server: $server))->getContent());
        foreach (['/wrong' => 500, '/unknown' => 500, '/bad' => 500, '/missing' => 404] as $path => $status) {
            $response = $entry->handle(Request::create($path, server: $server));
            self::assertSame($status, $response->getStatusCode());
            self::assertFalse($response->headers->has('X-Inertia'));
        }
        $redirect = $entry->handle(Request::create('/tasks', 'POST', server: $server));
        self::assertSame(303, $redirect->getStatusCode());
        self::assertSame('/tasks', $redirect->headers->get('Location'));
        $normal = $entry->handle(Request::create('/json', server: $server));
        self::assertSame('{"normal":true}', $normal->getContent());
        self::assertFalse($normal->headers->has('X-Inertia'));
    }

    public function testMetadataWithoutBuildAndMissingManifestSafeError(): void
    {
        $app = $this->application(new ViteConfig('/nonexistent-build-root'));
        self::assertSame($app->get(PageRegistry::class)->metadata(), $app->declarations()->metadataFor('frontend', 'pages'));
        self::assertSame(500, $app->get(HttpEntrypoint::class)->handle(Request::create('/tasks'))->getStatusCode());
    }

    public function testFullFallbackAndVaryComposition(): void
    {
        $app = Application::configure(__DIR__)->with(
            new HttpModule(middleware: [static function (Request $request, Closure $next): Response {
                $response = $next($request);
                $response->setVary($request->headers->has('X-Test-Wildcard') ? '*' : 'Accept-Encoding', false);
                return $response;
            }]),
            new RoutingModule(__DIR__ . '/../../Fixtures/Frontend/routes.php', resultResolver: InertiaRenderer::class),
            new FrontendModule(__DIR__ . '/../../Fixtures/Frontend/pages.php', new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173')),
        )->build();
        $entry = $app->get(HttpEntrypoint::class);
        $server = ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev'];
        $base = $entry->handle(Request::create('/tasks', server: $server));
        self::assertContains('Accept-Encoding', $base->getVary());
        self::assertContains('X-Inertia', $base->getVary());
        $wildcard = $entry->handle(Request::create('/tasks', server: $server + ['HTTP_X_TEST_WILDCARD' => '1']));
        self::assertContains('*', $wildcard->getVary());
        $fallback = $entry->handle(Request::create('/tasks', server: $server + [
            'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Tasks/Index',
            'HTTP_X_INERTIA_PARTIAL_DATA' => 'title',
            'HTTP_X_INERTIA_RESET' => 'tasks',
            'HTTP_PURPOSE' => 'prefetch',
        ]));
        self::assertSame($base->getContent(), $fallback->getContent());
        self::assertTrue($fallback->headers->hasCacheControlDirective('private'));
        self::assertTrue($fallback->headers->hasCacheControlDirective('no-store'));
        self::assertSame(405, $entry->handle(Request::create('/show', 'POST', server: $server))->getStatusCode());
        $head = $entry->handle(Request::create('/tasks', 'HEAD', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'stale']));
        self::assertSame(200, $head->getStatusCode());
        self::assertSame('', $head->getContent());
    }

    public function testRejectsPostOnlyRedirect(): void
    {
        $app = $this->application(new ViteConfig('/missing'));
        $this->expectException(LogicException::class);
        $app->get(PageRedirect::class)->toRoute('create');
    }

    public function testRejectsFragmentRedirect(): void
    {
        $app = $this->application(new ViteConfig('/missing'));
        $this->expectException(LogicException::class);
        $app->get(PageRedirect::class)->toRoute('tasks', ['_fragment' => 'fragment']);
    }

    public function testSealedBindings(): void
    {
        foreach ([PageRegistry::class, ViteConfig::class, ViteResolver::class, InertiaRenderer::class, PageRedirect::class] as $binding) {
            $builder = Application::configure(__DIR__)->with(
                new HttpModule(),
                new RoutingModule(__DIR__ . '/../../Fixtures/Frontend/routes.php', resultResolver: InertiaRenderer::class),
                new FrontendModule(__DIR__ . '/../../Fixtures/Frontend/pages.php', new ViteConfig('/missing')),
            );
            try {
                $builder->override($binding, 'frontend', value(new stdClass()))->declare();
                self::fail('Sealed binding was overwritten.');
            } catch (LogicException $error) {
                self::assertStringContainsString('not overridable', $error->getMessage());
            }
        }
    }

    public function testVersionNegotiationUsesOriginalTransport(): void
    {
        $app = Application::configure(__DIR__)->with(
            new HttpModule(middleware: [static function (Request $request, Closure $next): Response {
                $request->setMethod($request->isMethod('GET') ? 'HEAD' : 'GET');
                return $next($request);
            }]),
            new RoutingModule(__DIR__ . '/../../Fixtures/Frontend/routes.php', resultResolver: InertiaRenderer::class),
            new FrontendModule(__DIR__ . '/../../Fixtures/Frontend/pages.php', new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173')),
        )->build();
        $entry = $app->get(HttpEntrypoint::class);
        $server = ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'old'];
        foreach (['HEAD' => 200, 'GET' => 409, 'POST' => 200] as $method => $status) {
            $response = $entry->handle(Request::create('/tasks', $method, server: $server));
            self::assertSame($status, $response->getStatusCode(), $method);
            self::assertSame($status === 409, $response->headers->has('X-Inertia-Location'));
            if ($method === 'HEAD') {
                self::assertSame('', $response->getContent());
            }
        }
    }

    public function testVersionConflictUsesOriginalHeadersAndOrigin(): void
    {
        $app = Application::configure(__DIR__)->with(
            new HttpModule(['localhost', '127.0.0.1'], middleware: [static function (Request $request, Closure $next): Response {
                $request->headers->set('X-Inertia', 'false');
                $request->headers->set('X-Inertia-Version', 'dev');
                $request->headers->set('Host', '127.0.0.1');
                $request->server->set('HTTPS', 'off');
                return $next($request);
            }]),
            new RoutingModule(__DIR__ . '/../../Fixtures/Frontend/routes.php', resultResolver: InertiaRenderer::class),
            new FrontendModule(__DIR__ . '/../../Fixtures/Frontend/pages.php', new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173')),
        )->build();
        $response = $app->get(HttpEntrypoint::class)->handle(Request::create(
            'https://localhost/tasks?filter=all',
            server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'old'],
        ));
        self::assertSame(409, $response->getStatusCode());
        self::assertSame('https://localhost/tasks?filter=all', $response->headers->get('X-Inertia-Location'));
    }

    public function testTransportSnapshotIsIsolatedAndClearedOnEveryExit(): void
    {
        $app = $this->application(new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173'));
        $entry = $app->get(HttpEntrypoint::class);
        $transport = $app->get(RequestTransport::class);
        foreach (['/tasks' => 200, '/missing' => 404, '/bad' => 500, '/show' => 500] as $path => $status) {
            $request = Request::create('https://localhost' . $path);
            // Reuse the same Request to prove cleanup, not only weak-key collection.
            for ($attempt = 0; $attempt < 2; ++$attempt) {
                $response = $entry->handle($request, static function (Request $current, Closure $next) use ($transport, $path): Response {
                    $copy = $transport->original($current);
                    $copy->setMethod('POST');
                    $copy->headers->set('Host', 'untrusted.test');
                    $original = $transport->original($current);
                    self::assertSame('GET', $original->getMethod());
                    self::assertSame('https://localhost', $original->getSchemeAndHttpHost());
                    if ($path === '/show') {
                        throw new LogicException('Boundary fixture failure.');
                    }
                    return $next($current);
                });
                self::assertSame($status, $response->getStatusCode());
                try {
                    $transport->original($request);
                    self::fail('Transport snapshot leaked after request.');
                } catch (LogicException $error) {
                    self::assertSame('No active HTTP transport.', $error->getMessage());
                }
            }
        }
    }
}
