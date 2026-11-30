<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Example\Tasks\TaskApplication;
use Framework\Core\Registration;
use Framework\Http\HostPolicy;
use Framework\Http\HttpEntrypoint;
use Framework\Session\SessionBoundary;
use Framework\Tests\Fixtures\Core\TestModule;
use Framework\Tests\Fixtures\Database\ProbeSlot;
use Framework\Tests\Fixtures\Types\Fixture;
use Framework\Types\ContractGenerator;
use Symfony\Component\HttpFoundation\Request;

use function DI\factory;
use function Framework\Tests\Fixtures\Database\probeBuilder;

$repo = dirname(__DIR__, 4);
require $repo . '/vendor/autoload.php';
require $argv[4];
require $repo . '/research/spikes/m4/connection.php';
require __DIR__ . '/Probe.php';

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new LogicException($label);
    }
    $GLOBALS['checks'][] = $label;
}

try {
    [$script, $coldRoot, $httpRoot, $typesRoot] = $argv;
    $cold = new ProbeSlot(static fn (): never => throw new LogicException('Connection resolution forbidden'));
    $base = TaskApplication::configure($coldRoot)->declare();
    $builder = probeBuilder($coldRoot, $cold);
    $snapshot = $builder->declare();
    $app = $builder->build();
    $app->get(HostPolicy::class)->validate(Request::create('http://localhost/build/assets/probe.js'));
    check($cold->resolutions === 0, 'declare/build/HostPolicy cold');
    check($base->metadata === $snapshot->metadata, 'identical route/page metadata');
    $selection = require $repo . '/examples/tasks/type-exports.php';
    $generator = new ContractGenerator();
    $generated = $generator->generate($snapshot, $selection);
    check($generated === $generator->generate($base, $selection), 'same generated contracts');
    foreach ($generated as $name => $source) {
        check($source === file_get_contents($repo . '/examples/tasks/src/generated/' . $name . '.ts'), 'unchanged generated ' . $name);
    }
    $fixture = Fixture::builder($typesRoot)->with(new TestModule('database-probe', [], static function (Registration $r) use ($cold): void {
        $r->define(Connection::class, factory(static fn (): Connection => $cold->resolve()));
    }));
    $generator->generate($fixture->declare(), Fixture::selection());
    check($cold->resolutions === 0, 'type fixture controller/store/connection sentinels');
    if (($argv[5] ?? '') === '--cold-only') {
        foreach ($GLOBALS['checks'] as $label) {
            echo $label . ": PASS\n";
        }
        exit(0);
    }
    $first = new ProbeSlot(static fn (): Connection => ownedConnection());
    $other = [];
    foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASSWORD', 'MARKER'] as $key) {
        $other['M4_DB_' . $key] = getenv('M4_OTHER_' . $key);
    }
    $second = new ProbeSlot(static fn (): Connection => ownedConnection($other));
    $a = probeBuilder($coldRoot, $first)->build();
    $b = probeBuilder($coldRoot, $second)->build();
    check($first->resolutions === 0 && $second->resolutions === 0, 'lazy independent graphs');
    try {
        $c1 = $a->get(Connection::class);
        $c2 = $b->get(Connection::class);
        check($c1 === $a->get(Connection::class) && $c1 !== $c2, 'one native connection per graph');
        check($c1->fetchOne('SELECT current_database()') === 'framework' && $c2->fetchOne('SELECT current_database()') === 'laravel', 'different graph configuration');
        check($c1->fetchOne('SELECT pg_backend_pid()') !== $c2->fetchOne('SELECT pg_backend_pid()'), 'independent PostgreSQL sessions');
        ob_start();
        var_dump($a, $a->declarations(), $first);
        $debug = ob_get_clean();
        check(!str_contains($debug, getenv('M4_DB_PASSWORD')) && !str_contains($debug, getenv('M4_DB_HOST')), 'no secrets in framework debug/snapshot');
    } finally {
        $first->close();
        $second->close();
    }
    check(!$c1->isConnected() && !$c2->isConnected(), 'explicit close both graphs');

    $run = static function (string $uri, string $method, ProbeSlot $slot) use ($httpRoot) {
        $app = probeBuilder($httpRoot, $slot)->build();
        $response = $app->get(HttpEntrypoint::class)->handle(
            Request::create($uri, $method),
            static fn ($request, $next) => $slot->around($app->get(SessionBoundary::class), $request, $next),
        );

        return $response;
    };
    $guard = new ProbeSlot(static fn (): never => throw new LogicException('Connection resolution forbidden'));
    $response = $run('http://invalid.example/probe/ping', 'GET', $guard);
    check($response->getStatusCode() === 400 && $guard->resolutions === 0, 'host reject before DB');
    $response = $run('http://localhost/probe/csrf', 'POST', $guard);
    check($response->getStatusCode() === 403 && $guard->resolutions === 0, 'CSRF reject before DB');
    $slot = new ProbeSlot(static fn (): Connection => ownedConnection());
    $response = $run('http://localhost/probe/open', 'GET', $slot);
    check($response->getStatusCode() === 200 && $response->getContent() === 'open' && $slot->closed === 1, 'HTTP cleanup after prepared response');
    $slot = new ProbeSlot(static fn (): Connection => ownedConnection());
    $response = $run('http://localhost/probe/fail', 'GET', $slot);
    check($response->getStatusCode() === 500 && $response->getContent() === 'Internal Server Error' && $slot->closed === 1, 'safe controller failure cleanup');
    $slot = new ProbeSlot(static fn (): Connection => ownedConnection(), true);
    $response = $run('http://localhost/probe/ping', 'GET', $slot);
    check($response->getStatusCode() === 500 && $response->getContent() === 'Internal Server Error' && $slot->closed === 1, 'safe cleanup failure');
    $wrong = [];
    foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASSWORD', 'MARKER'] as $key) {
        $wrong['M4_DB_' . $key] = getenv('M4_DB_' . $key);
    }
    $wrong['M4_DB_PASSWORD'] = str_repeat('0', 64);
    $slot = new ProbeSlot(static fn (): Connection => ownedConnection($wrong));
    $response = $run('http://localhost/probe/ping', 'GET', $slot);
    check($response->getStatusCode() === 500 && $response->getContent() === 'Internal Server Error' && $slot->resolutions === 1 && $slot->closed === 0, 'safe failed factory and no cleanup resolution');
    $db = ownedConnection();
    check($db->fetchOne('SELECT count(*) FROM lifecycle_probe') === 0, 'rollback all unfinished nested transactions');
    $db->close();
    foreach ($GLOBALS['checks'] as $label) {
        echo $label . ": PASS\n";
    }
} catch (Throwable $error) {
    // No exception message or trace: fixture connection details are sensitive.
    fwrite(STDERR, 'Lifecycle check failed at ' . basename($error->getFile()) . ':' . $error->getLine() . ' (' . $error::class . ")\n");
    foreach ($GLOBALS['checks'] ?? [] as $label) {
        fwrite(STDERR, $label . ": PASS\n");
    }
    exit(1);
}
