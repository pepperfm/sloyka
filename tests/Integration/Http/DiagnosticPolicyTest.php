<?php

declare(strict_types=1);

namespace Framework\Tests\Integration\Http;

use Framework\Core\Application;
use Framework\Http\DiagnosticPolicy;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;
use Symfony\Component\HttpFoundation\Response;
use Framework\Http\InputError;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class DiagnosticPolicyTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    private function request(string $address = '127.0.0.1'): Request
    {
        return Request::create('http://localhost/failure?private=QUERY_CANARY', server: [
            'REMOTE_ADDR' => $address,
            'HTTP_COOKIE' => 'private=COOKIE_CANARY',
            'HTTP_AUTHORIZATION' => 'Bearer AUTH_CANARY',
        ]);
    }

    public function testLocalResponseContainsOnlyBoundedDiagnosticMetadata(): void
    {
        $policy = new DiagnosticPolicy(self::ROOT, enabled: true);
        $error = new \RuntimeException('SECRET_CANARY <script>alert(1)</script>', 0, new \LogicException('PREVIOUS_CANARY'));
        $request = $this->request();
        $request->headers->set('X-Inertia', 'true');
        $request->headers->set('Accept', 'application/json');
        $response = $policy->response($error, $request);
        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($response->headers->has('X-Inertia'));
        $body = $response->getContent();
        self::assertIsString($body);
        self::assertStringContainsString('RuntimeException', $body);
        self::assertStringContainsString('tests/Integration/Http/DiagnosticPolicyTest.php', $body);
        foreach (['SECRET_CANARY', 'PREVIOUS_CANARY', 'QUERY_CANARY', 'COOKIE_CANARY', 'AUTH_CANARY', '<script>', (string) realpath(self::ROOT)] as $secret) {
            self::assertStringNotContainsString($secret, $body);
        }
        self::assertLessThan(8192, strlen($body));
    }

    public function testDefaultRemoteAndProxyRequestsStayOpaque(): void
    {
        $error = new \RuntimeException('PRIVATE_CANARY');
        self::assertSame('Internal Server Error', (new DiagnosticPolicy(self::ROOT))->response($error, $this->request())->getContent());
        $policy = new DiagnosticPolicy(self::ROOT, enabled: true);
        self::assertSame('Internal Server Error', $policy->response($error, $this->request('203.0.113.8'))->getContent());
        self::assertSame('Internal Server Error', $policy->response($error, null)->getContent());
        foreach (['Forwarded', 'X-Forwarded-For', 'X-Forwarded-Host', 'Via', 'X-Real-IP', 'X-Forwarded-Anything'] as $name) {
            $request = $this->request();
            $request->headers->set($name, '127.0.0.1');
            self::assertSame('Internal Server Error', $policy->response($error, $request)->getContent(), $name);
        }
        $remote = $this->request('203.0.113.8');
        $remote->headers->set('X-Forwarded-For', '127.0.0.1');
        self::assertSame('Internal Server Error', $policy->response($error, $remote)->getContent());
        self::assertSame('Bad Request', $policy->response(new InputError('PRIVATE'), $this->request())->getContent());
    }

    public function testNativeListenerAndOuterBoundaryUseOriginalTransport(): void
    {
        foreach ([true, false] as $enabled) {
            $policy = new DiagnosticPolicy(self::ROOT, enabled: $enabled);
            $app = Application::configure(self::ROOT)->with(
                new HttpModule(middleware: [static function (Request $request, \Closure $next): Response {
                    $request->server->set('REMOTE_ADDR', '127.0.0.1');
                    $request->headers->remove('X-Forwarded-For');

                    return $next($request);
                }], diagnostics: $policy),
                new RoutingModule(self::ROOT . '/tests/Fixtures/Http/diagnostic-routes.php'),
            )->build();
            self::assertSame($policy, $app->get(DiagnosticPolicy::class));
            $entrypoint = $app->get(HttpEntrypoint::class);
            foreach (['/controller', '/di', '/prepare', '/middleware', '/deep'] as $path) {
                $request = Request::create('http://localhost' . $path, server: ['REMOTE_ADDR' => '127.0.0.1']);
                $response = $entrypoint->handle($request);
                self::assertSame(500, $response->getStatusCode(), $path);
                $body = $response->getContent();
                self::assertIsString($body);
                self::assertStringNotContainsString('PRIVATE_CANARY', $body);
                if ($enabled) {
                    self::assertStringContainsString('Local diagnostics', $body, $path);
                    self::assertLessThanOrEqual(12, substr_count($body, '<li>'));
                } else {
                    self::assertSame('Internal Server Error', $body);
                }
                $remote = Request::create('http://localhost' . $path, server: ['REMOTE_ADDR' => '203.0.113.8']);
                self::assertSame('Internal Server Error', $entrypoint->handle($remote)->getContent(), $path);
                $proxied = Request::create('http://localhost' . $path, server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1']);
                self::assertSame('Internal Server Error', $entrypoint->handle($proxied)->getContent(), $path);
            }
            $head = $entrypoint->handle(Request::create('http://localhost/controller', 'HEAD', server: ['REMOTE_ADDR' => '127.0.0.1']));
            self::assertSame(500, $head->getStatusCode());
            self::assertSame('', $head->getContent());
            $input = $entrypoint->handle(Request::create('http://localhost/input', server: ['REMOTE_ADDR' => '127.0.0.1']));
            self::assertSame(400, $input->getStatusCode());
            self::assertSame('Bad Request', $input->getContent());
            $missing = $entrypoint->handle(Request::create('http://localhost/missing', server: ['REMOTE_ADDR' => '127.0.0.1']));
            self::assertSame(404, $missing->getStatusCode());
            $method = $entrypoint->handle(Request::create('http://localhost/', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1']));
            self::assertSame(405, $method->getStatusCode());
            self::assertStringContainsString('HEAD', (string) $method->headers->get('Allow'));
            $cleanup = $entrypoint->handle(Request::create('http://localhost/', server: ['REMOTE_ADDR' => '127.0.0.1']), static function (Request $current, \Closure $next): Response {
                $next($current);
                throw new \RuntimeException('CLEANUP_PRIVATE_CANARY');
            });
            self::assertSame(500, $cleanup->getStatusCode());
            self::assertStringNotContainsString('CLEANUP_PRIVATE_CANARY', (string) $cleanup->getContent());
            self::assertSame($enabled, str_contains((string) $cleanup->getContent(), 'Local diagnostics'));
        }
    }

    public function testExternalAndAnonymousExceptionSourcePathsAreNotDisclosed(): void
    {
        $dir = sys_get_temp_dir() . '/PATH_PRIVATE_CANARY_' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($dir, 0700));
        $file = $dir . '/external.php';
        file_put_contents($file, '<?php return new class("MESSAGE_PRIVATE_CANARY") extends \RuntimeException {};');
        try {
            $error = require $file;
            self::assertInstanceOf(\Throwable::class, $error);
            $body = (new DiagnosticPolicy(self::ROOT, enabled: true))->response($error, $this->request())->getContent();
            self::assertIsString($body);
            self::assertStringContainsString('class unavailable', $body);
            self::assertStringContainsString('[external or unavailable source]', $body);
            self::assertStringNotContainsString('PRIVATE_CANARY', $body);
        } finally {
            unlink($file);
            rmdir($dir);
        }
    }

    public function testRendererFailureIsOpaque(): void
    {
        $policy = new DiagnosticPolicy(self::ROOT, enabled: true, renderer: static fn (): never => throw new \LogicException('RENDERER_CANARY'));
        $response = $policy->response(new \RuntimeException('PRIVATE'), $this->request());
        self::assertSame(500, $response->getStatusCode());
        self::assertSame('Internal Server Error', $response->getContent());
    }
}
