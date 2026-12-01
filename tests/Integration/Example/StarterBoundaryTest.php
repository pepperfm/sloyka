<?php

declare(strict_types=1);

namespace Sloyka\Tests\Integration\Example;

use Sloyka\Core\Application;
use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Database\DatabaseModule;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Sloyka\Session\Lifecycle\SessionConfig;
use Sloyka\Session\SessionModule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class StarterBoundaryTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../../sloyka-installer/templates/vue';

    public function testSessionFailureBeforeNextClosesColdDatabaseGraph(): void
    {
        $app = $this->application();
        $boundary = require self::ROOT . '/bootstrap/request.php';
        $called = false;
        $response = $app->get(HttpEntrypoint::class)->handle(
            Request::create('http://localhost/'),
            static function (Request $request, \Closure $next) use ($app, $boundary, &$called): Response {
                return $boundary($app, $request, static function (Request $current) use ($next, &$called): Response {
                    $called = true;

                    return $next($current);
                });
            },
        );
        $this->assertSame(500, $response->getStatusCode());
        $this->assertFalse($called);
        $this->assertSame(['resolved' => false, 'closed' => true], $app->get(ConnectionLifecycle::class)->__debugInfo());
        $second = $this->application();
        $this->assertNotSame($app, $second);
        $this->assertSame(['resolved' => false, 'closed' => false], $second->get(ConnectionLifecycle::class)->__debugInfo());
    }

    private function application(): Application
    {
        return Application::configure(self::ROOT)->with(
            new HttpModule(),
            new RoutingModule(__DIR__ . '/../../Fixtures/Routing/routes.php'),
            new DatabaseModule(static fn(): never => throw new \LogicException('Database must stay cold.')),
            new SessionModule(new SessionConfig(self::ROOT . '/missing-storage', self::ROOT . '/public')),
        )->build();
    }
}
