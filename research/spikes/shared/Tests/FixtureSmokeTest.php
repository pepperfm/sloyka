<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Tests;

use Framework\Spikes\Shared\Di\Consumer;
use Framework\Spikes\Shared\Di\DefaultGreeting;
use Framework\Spikes\Shared\Di\FixtureConfig;
use Framework\Spikes\Shared\Di\FixtureFactory;
use Framework\Spikes\Shared\Di\IdentityCapturingService;
use Framework\Spikes\Shared\Di\OperationFailure;
use Framework\Spikes\Shared\Di\OperationIdentity;
use Framework\Spikes\Shared\Di\ResourceProbe;
use Framework\Spikes\Shared\Di\SharedService;
use PHPUnit\Framework\TestCase;

// Проверка общих fixtures, не результат сравнения DI-контейнеров.
final class FixtureSmokeTest extends TestCase
{
    public function testConsumerAndFactory(): void
    {
        $config = new FixtureConfig('fixture');
        $consumer = new Consumer(new DefaultGreeting(), $config);

        self::assertSame('fixture:hello', $consumer->message());
        self::assertSame('fixture:hello', (new FixtureFactory($config))->create()->message());
    }

    public function testIdentityFixturesExposeStaleCapture(): void
    {
        $a = new OperationIdentity('A');
        $b = new OperationIdentity('B');
        $shared = new SharedService();
        $captured = new IdentityCapturingService($a);

        self::assertSame('A', $shared->describe($a));
        self::assertSame('B', $shared->describe($b));
        self::assertNotSame($b->value, $captured->identity->value);
    }

    public function testResourceCleanupIsObservable(): void
    {
        $resource = new ResourceProbe();
        self::assertFalse($resource->closed);

        try {
            throw new OperationFailure('fixture');
        } catch (OperationFailure $failure) {
            self::assertSame('fixture', $failure->getMessage());
        } finally {
            $resource->close();
        }

        self::assertTrue($resource->closed);
    }
}
