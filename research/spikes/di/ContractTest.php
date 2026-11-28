<?php

declare(strict_types=1);

namespace Framework\Spikes\DiTests;

use Framework\Spikes\Shared\Di\Consumer;
use Framework\Spikes\Shared\Di\Greeting;
use Framework\Spikes\Shared\Di\IdentityCapturingService;
use Framework\Spikes\Shared\Di\OperationFailure;
use Framework\Spikes\Shared\Di\OperationIdentity;
use Framework\Spikes\Shared\Di\ResourceProbe;
use Framework\Spikes\Shared\Di\SharedService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

// Общий исполняемый контракт; не часть runtime API.
abstract class ContractTest extends TestCase
{
    abstract protected function build(string $identity = 'A'): ContainerInterface;

    public function testConstructorAliasAndConfig(): void
    {
        $container = $this->build();
        $consumer = $container->get(Consumer::class);
        self::assertInstanceOf(Consumer::class, $consumer);
        self::assertSame($container->get(Greeting::class), $consumer->greeting);
        self::assertSame('fixture:hello', $consumer->message());
    }

    public function testFactory(): void
    {
        $container = $this->build();
        $consumer = $container->get('factory.consumer');
        self::assertInstanceOf(Consumer::class, $consumer);
        self::assertSame('fixture:hello', $consumer->message());
        self::assertNotSame($container->get(Consumer::class), $consumer);
    }

    public function testSharedWithinGraph(): void
    {
        $container = $this->build();
        $shared = $container->get(SharedService::class);
        self::assertInstanceOf(SharedService::class, $shared);
        self::assertSame($shared, $container->get(SharedService::class));
    }

    public function testMissingService(): void
    {
        $container = $this->build();
        $this->expectException(NotFoundExceptionInterface::class);
        $this->expectExceptionMessage('missing.fixture.service');
        $container->get('missing.fixture.service');
    }

    public function testFreshGraphsAndCleanup(): void
    {
        $previous = null;
        $previousCaptured = null;
        $resources = [];
        foreach (['A', 'B', 'failure', 'C'] as $name) {
            $container = $this->build($name);
            $identity = $container->get(OperationIdentity::class);
            $service = $container->get(SharedService::class);
            $captured = $container->get(IdentityCapturingService::class);
            $resource = $container->get(ResourceProbe::class);
            self::assertInstanceOf(OperationIdentity::class, $identity);
            self::assertInstanceOf(SharedService::class, $service);
            self::assertInstanceOf(IdentityCapturingService::class, $captured);
            self::assertInstanceOf(ResourceProbe::class, $resource);
            self::assertFalse($resource->closed);
            self::assertNotSame($previous, $service);
            self::assertNotSame($previousCaptured, $captured);
            try {
                self::assertSame($name, $service->describe($identity));
                self::assertSame($identity, $captured->identity);
                self::assertSame($name, $captured->identity->value);
                if ($name === 'failure') {
                    throw new OperationFailure('fixture');
                }
            } catch (OperationFailure $failure) {
                self::assertSame('fixture', $failure->getMessage());
                self::assertSame('failure', $name);
            } finally {
                $resource->close();
            }
            self::assertTrue($resource->closed);
            $previous = $service;
            $previousCaptured = $captured;
            $resources[] = $resource;
        }
        foreach ($resources as $resource) {
            self::assertTrue($resource->closed);
        }
    }

    public function testNegativeControlDetectsCapturedIdentity(): void
    {
        $a = $this->build('A');
        $b = $this->build('B');
        $captured = $a->get(IdentityCapturingService::class);
        $identity = $b->get(OperationIdentity::class);
        self::assertInstanceOf(IdentityCapturingService::class, $captured);
        self::assertInstanceOf(OperationIdentity::class, $identity);
        self::assertSame('A', $captured->identity->value);
        self::assertSame('B', $identity->value);
        self::assertNotSame($identity->value, $captured->identity->value);
    }
}
