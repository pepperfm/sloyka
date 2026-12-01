<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Sloyka\Core\Application;
use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Database\Connection\DatabaseConfig;
use Sloyka\Database\DatabaseModule;
use Sloyka\Http\Diagnostics\DiagnosticPolicy;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Sloyka\Session\Lifecycle\SessionConfig;
use Sloyka\Session\SessionModule;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

final class ProbeFailure extends \RuntimeException
{
}

function verify(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new \ProbeFailure($reason);
    }
}

final class CleanupObservation
{
    public bool $returned = false;

    public ?string $rollbackState = null;
}

final readonly class DatabaseController
{
    public function __construct(private Connection $db)
    {
    }

    public function open(): Response
    {
        $this->db->beginTransaction();
        $this->db->executeStatement('INSERT INTO consumer_probe VALUES (3)');

        return new Response('open');
    }

    public function fail(): Response
    {
        $this->db->beginTransaction();
        $this->db->executeStatement('INSERT INTO consumer_probe VALUES (4)');
        throw new \LogicException('private SQL detail');
    }

    public function lost(): Response
    {
        $this->db->beginTransaction();
        $this->db->executeStatement('INSERT INTO consumer_probe VALUES (5)');
        $this->db->beginTransaction();
        /* Deliberately invalidate DBAL's nested savepoint on this owned connection. */
        /* The native rollback must now fail with a PostgreSQL savepoint error. */
        $this->db->releaseSavepoint('DOCTRINE_2');

        return new Response('lost');
    }
}

/* Exercise the exact starter boundary, not a local reimplementation of its cleanup. */
function verifyStarterBoundary(string $root, DatabaseConfig $config, bool $debug = false): void
{
    $boundary = require dirname(__DIR__, 3) . '/sloyka-installer/templates/vue/bootstrap/request.php';
    $storage = $root . '/sessions';
    $public = $root . '/public';
    $cookie = [];
    $saved = null;
    $sessionId = session_id();
    $savePath = ini_get('session.save_path');
    foreach (['open' => 200, 'fail' => 500, 'lost' => 500] as $action => $status) {
        $app = Application::configure($root)->with(
            new HttpModule(diagnostics: new DiagnosticPolicy(dirname(__DIR__, 3), enabled: $debug)),
            new RoutingModule($root . '/routes.php'),
            new DatabaseModule(static fn(): DatabaseConfig => $config),
            new SessionModule(new SessionConfig($storage, $public, cookieName: 'SLOYKASID')),
        )->build();
        $connection = $app->get(Connection::class);
        $lifecycle = $app->get(ConnectionLifecycle::class);
        $observation = new \CleanupObservation();
        $response = $app->get(HttpEntrypoint::class)->handle(
            Request::create('http://localhost/' . $action, cookies: $cookie, server: ['REMOTE_ADDR' => '127.0.0.1']),
            static function (Request $request, \Closure $next) use ($app, $boundary, $observation, $action): Response {
                try {
                    return $boundary($app, $request, static function (Request $current) use ($next, $observation, $action): Response {
                        $current->getSession()->set('boundary_probe', $action);
                        $prepared = $next($current);
                        $observation->returned = $prepared->getStatusCode() === 200 && $prepared->getContent() === $action;

                        return $prepared;
                    });
                } catch (DriverException $error) {
                    $observation->rollbackState = $error->getSQLState();
                    throw $error;
                }
            },
        );

        verify($response->getStatusCode() === $status, 'Unexpected starter boundary status: ' . $action);
        $body = $response->getContent();
        if ($debug && $status === 500) {
            if (!is_string($body)) {
                throw new \ProbeFailure('Missing diagnostic body.');
            }
            verify(str_contains($body, 'Local diagnostics'), 'Missing local DB diagnostic.');
            verify($response->headers->hasCacheControlDirective('no-store'), 'Diagnostic cache policy missing.');
            foreach (['private SQL detail', 'DOCTRINE_2', '3B001', getenv('M4_DB_PASSWORD'), getenv('M4_DB_HOST')] as $private) {
                verify(!is_string($private) || $private === '' || !str_contains($body, $private), 'Database diagnostic disclosed private data.');
            }
        } else {
            verify($body === ($status === 500 ? 'Internal Server Error' : 'open'), 'Unsafe starter boundary body.');
        }
        verify(!$connection->isConnected(), 'Starter did not close connection: ' . $action);
        verify($lifecycle->__debugInfo() === ['resolved' => false, 'closed' => true], 'Starter graph not closed.');
        verify(session_status() === PHP_SESSION_NONE && session_id() === $sessionId && ini_get('session.save_path') === $savePath, 'Native session state not restored.');
        verify($observation->rollbackState === ($action === 'lost' ? '3B001' : null), 'Unexpected starter rollback state.');
        verify($observation->returned === ($action !== 'fail'), 'Unexpected prepared controller response.');
        $cookies = $response->headers->getCookies();
        if ($status === 200) {
            verify(count($cookies) === 1 && $cookies[0]->getName() === 'SLOYKASID', 'Missing starter session cookie.');
            $id = $cookies[0]->getValue();
            verify(is_string($id) && preg_match('/^[a-zA-Z0-9,-]{22,250}$/D', $id) === 1, 'Invalid session identifier.');
            $cookie = ['SLOYKASID' => $id];
            $saved = file_get_contents($storage . '/sess_' . $id);
            verify(is_string($saved) && str_contains($saved, 'open'), 'Successful session was not persisted.');
        } else {
            verify($cookies === [], 'Failed starter boundary emitted a cookie.');
            verify(is_string($saved) && isset($cookie['SLOYKASID']) && file_get_contents($storage . '/sess_' . $cookie['SLOYKASID']) === $saved, 'Failed starter boundary changed persisted session.');
        }
    }

}

try {
    $root = $argv[1] ?? throw new \RuntimeException('Missing owned routes.');
    $read = static function (string $key): string {
        $value = getenv('M4_DB_' . $key);
        if (!is_string($value) || $value === '') {
            throw new \RuntimeException('Owned endpoint required.');
        }

        return $value;
    };
    $socket = $read('HOST');
    $port = $read('PORT');
    $database = $read('NAME');
    $user = $read('USER');
    $marker = $read('MARKER');
    verify(preg_match('~^/(?:private/)?tmp/m4-pg-[a-zA-Z0-9_-]+/sock$~D', $socket) === 1 && is_dir($socket), 'Unexpected socket.');
    verify(ctype_digit($port) && (int) $port >= 1024 && (int) $port <= 65535 && $database === 'framework' && $user === 'framework_runtime', 'Unexpected endpoint.');
    $config = new DatabaseConfig($database, $user, $read('PASSWORD'), socket: $socket, port: (int) $port);
    $make = static fn(\Closure $factory) => Application::configure($root)->with(
        new HttpModule(),
        new RoutingModule($root . '/routes.php'),
        new DatabaseModule($factory),
    )->build();
    $identityApp = $make(static fn(): DatabaseConfig => $config);
    try {
        verify($identityApp->get(Connection::class)->fetchNumeric('SELECT current_database(), current_user, marker FROM runner_guard.identity') === [$database, $user, $marker], 'Wrong owned database identity.');
    } finally {
        $identityApp->get(ConnectionLifecycle::class)->close();
    }

    foreach (['open' => 200, 'fail' => 500, 'lost' => 500] as $action => $status) {
        $app = $make(static fn(): DatabaseConfig => $config);
        $db = $app->get(Connection::class);
        $lifecycle = $app->get(ConnectionLifecycle::class);
        $observation = new \CleanupObservation();
        $response = $app->get(HttpEntrypoint::class)->handle(
            Request::create('http://localhost/' . $action),
            static function (Request $request, \Closure $next) use ($lifecycle, $action, $observation): Response {
                try {
                    $prepared = $next($request);
                    $observation->returned = $prepared->getStatusCode() === 200 && $prepared->getContent() === $action;

                    return $prepared;
                } finally {
                    try {
                        $lifecycle->close();
                    } catch (DriverException $error) {
                        $observation->rollbackState = $error->getSQLState();
                        throw $error;
                    }
                }
            },
        );
        verify($response->getStatusCode() === $status, 'Unexpected HTTP status: ' . $action . ' got ' . $response->getStatusCode());
        verify($response->getContent() === ($status === 500 ? 'Internal Server Error' : 'open'), 'Unsafe HTTP body.');
        verify(!$db->isConnected(), 'Cleanup did not close: ' . $action);
        if ($action === 'lost') {
            verify($observation->returned && $observation->rollbackState === '3B001', 'Expected native cleanup SQLSTATE 3B001 after successful controller.');
        } else {
            verify($observation->rollbackState === null, 'Unexpected rollback exception.');
        }
    }

    $calls = 0;
    $app = $make(static function () use (&$calls): never {
        $calls++;
        throw new \LogicException('private configuration');
    });
    $response = $app->get(HttpEntrypoint::class)->handle(Request::create('http://invalid.example/open'));
    verify($response->getStatusCode() === 400 && $calls === 0, 'Host reject resolved DB.');
    $response = $app->get(HttpEntrypoint::class)->handle(
        Request::create('http://localhost/open'),
        static function (Request $request, \Closure $next) use ($app): Response {
            try {
                return $next($request);
            } finally {
                $app->get(ConnectionLifecycle::class)->close();
            }
        },
    );
    verify($response->getStatusCode() === 500 && $response->getContent() === 'Internal Server Error' && $calls === 1, 'Unsafe failed factory.');
    verifyStarterBoundary($root, $config);
    verifyStarterBoundary($root, $config, debug: true);
    echo "Starter request boundary: controller failure, native rollback failure, session commit/abort and graph closure PASS (debug=0 and debug=1)\n";
    echo "HTTP success, throw, native rollback failure, host/factory boundary PASS\n";
} catch (\ProbeFailure $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (\Throwable $error) {
    fwrite(STDERR, 'Database integration failed (' . $error::class . ') at line ' . $error->getLine() . PHP_EOL);
    exit(1);
}
