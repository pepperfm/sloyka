<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Frontend;

use Sloyka\Core\Application;
use Sloyka\Frontend\FrontendModule;
use Sloyka\Frontend\Inertia\InertiaRenderer;
use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Frontend\Pages\PageRedirect;
use Sloyka\Frontend\Vite\ViteResolver;
use Sloyka\Frontend\Vite\ViteConfig;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Http\Flash\FlashData;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Routing\RoutingModule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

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
        $this->assertSame(200, $html->getStatusCode());
        $this->assertSame('text/html; charset=UTF-8', $html->headers->get('Content-Type'));
        $this->assertContains('X-Inertia', $html->getVary());
        $this->assertTrue($html->headers->hasCacheControlDirective('no-store'));
        $body = (string) $html->getContent();
        $this->assertStringNotContainsString('</script><img', $body);
        $this->assertStringContainsString('http://127.0.0.1:45173/build/@vite/client', $body);
        $this->assertSame(1, preg_match('~<script type="application/json" data-page="app">(.*?)</script>~s', $body, $matches));
        $server = ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev'];
        $json = $entry->handle(Request::create('/tasks?filter=all', server: $server));
        $this->assertSame('true', $json->headers->get('X-Inertia'));
        $this->assertSame('application/json', $json->headers->get('Content-Type'));
        $this->assertSame($matches[1] ?? throw new \LogicException('Missing initial page JSON.'), $json->getContent());
        $this->assertStringContainsString('"tasks":[]', (string) $json->getContent());
        $this->assertStringContainsString('"errors":{}', (string) $json->getContent());
        foreach (['stale', ''] as $version) {
            $mismatch = $entry->handle(Request::create('/tasks?filter=all', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => $version]));
            $this->assertSame(409, $mismatch->getStatusCode());
            $this->assertSame('http://localhost/tasks?filter=all', $mismatch->headers->get('X-Inertia-Location'));
            $this->assertFalse($mismatch->headers->has('X-Inertia'));
            $this->assertSame('', $mismatch->getContent());
        }
        $this->assertSame('', $entry->handle(Request::create('/tasks', 'HEAD', server: $server))->getContent());
        foreach (['/wrong' => 500, '/unknown' => 500, '/bad' => 500, '/missing' => 404] as $path => $status) {
            $response = $entry->handle(Request::create($path, server: $server));
            $this->assertSame($status, $response->getStatusCode());
            $this->assertFalse($response->headers->has('X-Inertia'));
        }
        $redirect = $entry->handle(Request::create('/tasks', 'POST', server: $server));
        $this->assertSame(303, $redirect->getStatusCode());
        $this->assertSame('/tasks', $redirect->headers->get('Location'));
        $normal = $entry->handle(Request::create('/json', server: $server));
        $this->assertSame('{"normal":true}', $normal->getContent());
        $this->assertFalse($normal->headers->has('X-Inertia'));
    }

    public function testRedirectFlashIsDeliveredOnceToItsTarget(): void
    {
        $app = $this->application(new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173'));
        $entry = $app->get(HttpEntrypoint::class);
        $store = $app->get(FlashData::class);
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $boundary = static function (Request $request, \Closure $next) use ($session, $store): Response {
            $request->setSession($session);
            try {
                $response = $next($request);
                $store->finish($request, $response);

                return $response;
            } finally {
                $store->forget($request);
            }
        };
        $inertia = ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev'];
        $redirect = $entry->handle(Request::create('/flash/back', 'POST', server: ['HTTP_REFERER' => 'http://localhost/tasks?q=1']), $boundary);
        $this->assertSame(303, $redirect->getStatusCode());
        $this->assertSame('/tasks?q=1', $redirect->headers->get('Location'));

        $wrong = $entry->handle(Request::create('/tasks', server: $inertia), $boundary);
        $this->assertStringNotContainsString('"flash"', (string) $wrong->getContent());
        $prefetch = $entry->handle(Request::create('/tasks?q=1', server: $inertia + ['HTTP_SEC_PURPOSE' => 'prefetch']), $boundary);
        $this->assertStringNotContainsString('"flash"', (string) $prefetch->getContent());
        $conflict = $entry->handle(Request::create('/tasks?q=1', server: ['HTTP_X_INERTIA_VERSION' => 'old'] + $inertia), $boundary);
        $this->assertSame(409, $conflict->getStatusCode());
        $page = $entry->handle(Request::create('/tasks?q=1', server: $inertia), $boundary);
        $this->assertStringContainsString('"flash":{"message":"Saved"}', (string) $page->getContent());
        $again = $entry->handle(Request::create('/tasks?q=1', server: $inertia), $boundary);
        $this->assertStringNotContainsString('"flash"', (string) $again->getContent());

        $standalone = $entry->handle(Request::create('/flash/standalone', 'POST'), $boundary);
        $this->assertSame(303, $standalone->getStatusCode());
        $this->assertSame('/tasks', $standalone->headers->get('Location'));
        $page = $entry->handle(Request::create('/tasks', server: $inertia), $boundary);
        $this->assertStringContainsString('"message":"Saved"', (string) $page->getContent());
        $this->assertStringContainsString('"value":123', (string) $page->getContent());

        $this->assertSame(200, $entry->handle(Request::create('/flash/discard'))->getStatusCode());
        $again = $entry->handle(Request::create('/tasks', server: $inertia), $boundary);
        $this->assertStringNotContainsString('"flash"', (string) $again->getContent());
    }

    public function testBackFallbackAndOneResponseFlash(): void
    {
        $entry = $this->application(new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173'))->get(HttpEntrypoint::class);
        foreach (['https://external.test/tasks', '//external.test/tasks', '/\external.test/tasks', ''] as $referer) {
            $redirect = $entry->handle(Request::create('/back', 'POST', server: ['HTTP_REFERER' => $referer]));
            $this->assertSame(303, $redirect->getStatusCode());
            $this->assertSame('/tasks', $redirect->headers->get('Location'));
        }
        $this->assertSame(500, $entry->handle(Request::create('/flash/to-route', 'POST'))->getStatusCode());

        $rendered = $entry->handle(Request::create('/flash/inline', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']));
        $this->assertSame(200, $rendered->getStatusCode());
        $this->assertStringContainsString('"flash":{"message":"Inline"}', (string) $rendered->getContent());
    }

    public function testMetadataWithoutBuildAndMissingManifestSafeError(): void
    {
        $app = $this->application(new ViteConfig('/nonexistent-build-root'));
        $this->assertSame($app->get(PageRegistry::class)->metadata(), $app->declarations()->metadataFor('frontend', 'pages'));
        $this->assertSame(500, $app->get(HttpEntrypoint::class)->handle(Request::create('/tasks'))->getStatusCode());
    }

    public function testFullFallbackAndVaryComposition(): void
    {
        $app = Application::configure(__DIR__)->with(
            new HttpModule(middleware: [static function (Request $request, \Closure $next): Response {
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
        $this->assertContains('Accept-Encoding', $base->getVary());
        $this->assertContains('X-Inertia', $base->getVary());
        $wildcard = $entry->handle(Request::create('/tasks', server: $server + ['HTTP_X_TEST_WILDCARD' => '1']));
        $this->assertContains('*', $wildcard->getVary());
        $fallback = $entry->handle(Request::create('/tasks', server: $server + [
            'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Tasks/Index',
            'HTTP_X_INERTIA_PARTIAL_DATA' => 'title',
            'HTTP_X_INERTIA_RESET' => 'tasks',
            'HTTP_PURPOSE' => 'prefetch',
        ]));
        $this->assertSame($base->getContent(), $fallback->getContent());
        $this->assertTrue($fallback->headers->hasCacheControlDirective('private'));
        $this->assertTrue($fallback->headers->hasCacheControlDirective('no-store'));
        $this->assertSame(405, $entry->handle(Request::create('/show', 'POST', server: $server))->getStatusCode());
        $head = $entry->handle(Request::create('/tasks', 'HEAD', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'stale']));
        $this->assertSame(200, $head->getStatusCode());
        $this->assertSame('', $head->getContent());
    }

    public function testRejectsPostOnlyRedirect(): void
    {
        $app = $this->application(new ViteConfig('/missing'));
        $this->expectException(\LogicException::class);
        $app->get(PageRedirect::class)->toRoute('create');
    }

    public function testRejectsFragmentRedirect(): void
    {
        $app = $this->application(new ViteConfig('/missing'));
        $this->expectException(\LogicException::class);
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
                $builder->override($binding, 'frontend', value(new \stdClass()))->declare();
                $this->fail('Sealed binding was overwritten.');
            } catch (\LogicException $error) {
                $this->assertStringContainsString('not overridable', $error->getMessage());
            }
        }
    }

    public function testVersionNegotiationUsesOriginalTransport(): void
    {
        $app = Application::configure(__DIR__)->with(
            new HttpModule(middleware: [static function (Request $request, \Closure $next): Response {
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
            $this->assertSame($status, $response->getStatusCode(), $method);
            $this->assertSame($status === 409, $response->headers->has('X-Inertia-Location'));
            if ($method === 'HEAD') {
                $this->assertSame('', $response->getContent());
            }
        }
    }

    public function testVersionConflictUsesOriginalHeadersAndOrigin(): void
    {
        $app = Application::configure(__DIR__)->with(
            new HttpModule(['localhost', '127.0.0.1'], middleware: [static function (Request $request, \Closure $next): Response {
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
        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('https://localhost/tasks?filter=all', $response->headers->get('X-Inertia-Location'));
    }

    public function testTransportSnapshotIsIsolatedAndClearedOnEveryExit(): void
    {
        $app = $this->application(new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173'));
        $entry = $app->get(HttpEntrypoint::class);
        $transport = $app->get(RequestTransport::class);
        foreach (['/tasks' => 200, '/missing' => 404, '/bad' => 500, '/show' => 500] as $path => $status) {
            $request = Request::create('https://localhost' . $path);
            /* Reuse the same Request to prove cleanup, not only weak-key collection. */
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $response = $entry->handle($request, static function (Request $current, \Closure $next) use ($transport, $path): Response {
                    $copy = $transport->original($current);
                    $copy->setMethod('POST');
                    $copy->headers->set('Host', 'untrusted.test');
                    $original = $transport->original($current);
                    self::assertSame('GET', $original->getMethod());
                    self::assertSame('https://localhost', $original->getSchemeAndHttpHost());
                    if ($path === '/show') {
                        throw new \LogicException('Boundary fixture failure.');
                    }
                    return $next($current);
                });
                $this->assertSame($status, $response->getStatusCode());
                try {
                    $transport->original($request);
                    $this->fail('Transport snapshot leaked after request.');
                } catch (\LogicException $error) {
                    $this->assertSame('No active HTTP transport.', $error->getMessage());
                }
            }
        }
    }
}
