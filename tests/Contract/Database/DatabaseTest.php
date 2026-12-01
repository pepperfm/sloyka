<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Database;

use Doctrine\DBAL\Connection;
use Sloyka\Core\Application;
use Sloyka\Core\Composition\Registration;
use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Database\Connection\DatabaseConfig;
use Sloyka\Database\DatabaseModule;
use Sloyka\Tests\Fixtures\Core\TestModule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function DI\value;

final class DatabaseTest extends TestCase
{
    private function config(): DatabaseConfig
    {
        return new DatabaseConfig('fixture', 'fixture_user', 'fixture-secret', socket: '/tmp/absent-m4-socket', port: 15432);
    }

    public function testColdDeclarationsAndExplicitLazyBinding(): void
    {
        $calls = 0;
        $module = new DatabaseModule(function () use (&$calls): DatabaseConfig {
            $calls++;

            return $this->config();
        });
        $builder = Application::configure(__DIR__)->with($module);
        $snapshot = $builder->declare();
        $app = $builder->build();
        $this->assertSame(0, $calls);
        $this->assertSame([], $snapshot->metadata);
        $this->assertSame([
            ['id' => ConnectionLifecycle::class, 'owner' => 'database', 'overrides' => null],
            ['id' => Connection::class, 'owner' => 'database', 'overrides' => null],
        ], $snapshot->bindings);
        $lifecycle = $app->get(ConnectionLifecycle::class);
        $this->assertSame(0, $calls);
        $connection = $app->get(Connection::class);
        $this->assertSame(1, $calls);
        $this->assertFalse($connection->isConnected());
        $this->assertSame($connection, $app->get(Connection::class));
        $other = Application::configure(__DIR__)->with($module)->build();
        $second = $other->get(Connection::class);
        $this->assertNotSame($connection, $second);
        $this->assertSame(2, $calls);
        ob_start();
        var_dump($this->config(), $module, $builder, $snapshot, $app, $lifecycle);
        $debug = (string) ob_get_clean();
        $this->assertStringNotContainsString('fixture-secret', $debug);
        $this->assertStringNotContainsString('/tmp/absent-m4-socket', $debug);
        $lifecycle->close();
        $lifecycle->close();
        $other->get(ConnectionLifecycle::class)->close();
    }

    public function testClosingColdGraphDoesNotResolveConfiguration(): void
    {
        $app = Application::configure(__DIR__)->with(new DatabaseModule(static fn(): never => throw new \LogicException('Config accessed.')))->build();
        $app->get(ConnectionLifecycle::class)->close();
        $app->get(ConnectionLifecycle::class)->close();
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Database operation is closed.');
        $app->get(ConnectionLifecycle::class)->connection();
    }

    public function testDuplicateModuleRejected(): void
    {
        $module = new DatabaseModule(fn(): DatabaseConfig => $this->config());
        $this->expectException(\LogicException::class);
        Application::configure(__DIR__)->with($module, $module)->declare();
    }

    public function testOverrideConnectionRejected(): void
    {
        $this->expectException(\LogicException::class);
        Application::configure(__DIR__)->with(new DatabaseModule(fn(): DatabaseConfig => $this->config()))
            ->override(Connection::class, 'database', value(null))->declare();
    }

    public function testDuplicateBindingRejected(): void
    {
        $this->expectException(\LogicException::class);
        Application::configure(__DIR__)->with(
            new DatabaseModule(fn(): DatabaseConfig => $this->config()),
            new TestModule('collision', ['database'], static fn(Registration $r) => $r->define(Connection::class, value(null))),
        )->declare();
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('provideInvalidConfigIsRejectedWithoutSecretsCases')]
    public function testInvalidConfigIsRejectedWithoutSecrets(array $overrides): void
    {
        $params = array_replace(['database' => 'fixture', 'user' => 'fixture_user', 'password' => 'fixture-secret'], $overrides);
        try {
            /* Intentionally exercise the constructor's input boundary. */
            new DatabaseConfig(...$params);
            $this->fail('Invalid configuration accepted.');
        } catch (\InvalidArgumentException $error) {
            $this->assertStringNotContainsString('fixture-secret', $error->getMessage());
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidConfigIsRejectedWithoutSecretsCases(): iterable
    {
        yield 'no endpoint' => [[]];
        yield 'both endpoints' => [['host' => 'localhost', 'socket' => '/tmp/socket']];
        yield 'port zero' => [['host' => 'localhost', 'port' => 0]];
        yield 'port overflow' => [['host' => 'localhost', 'port' => 65536]];
        yield 'dsn injection' => [['host' => 'localhost;dbname=other']];
        yield 'relative socket' => [['socket' => 'tmp/socket']];
        yield 'url' => [['host' => 'postgresql://localhost']];
        yield 'socket injection' => [['socket' => '/tmp/a;port=1']];
        yield 'driver' => [['host' => 'localhost', 'driver' => 'pdo_mysql']];
        yield 'database' => [['host' => 'localhost', 'database' => 'invalid;host=evil']];
        yield 'empty password' => [['host' => 'localhost', 'password' => '']];
    }
}
