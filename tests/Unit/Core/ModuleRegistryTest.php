<?php

declare(strict_types=1);

namespace Framework\Tests\Unit\Core;

use Framework\Core\Application;
use Framework\Core\Registration;
use Framework\Core\Module;
use Framework\Tests\Fixtures\Core\TestModule;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModuleRegistryTest extends TestCase
{
    public function testStableDiamondOrderAndSingleRegistration(): void
    {
        $calls = [];
        $module = static function (string $name, string ...$dependencies) use (&$calls): TestModule {
            return new TestModule($name, array_values($dependencies), static function (Registration $r) use (&$calls, $name): void {
                $calls[] = $name;
            });
        };
        $builder = Application::configure(__DIR__)->with(
            $module('end', 'left', 'right'),
            $module('left', 'base'),
            $module('base'),
            $module('right', 'base'),
            $module('independent'),
        );
        $snapshot = $builder->declare();
        self::assertSame(['base', 'left', 'right', 'end', 'independent'], $calls);
        self::assertSame($calls, array_column($snapshot->modules, 'id'));
        self::assertSame($snapshot, $builder->declare());
        $builder->build();
        self::assertCount(5, $calls);
    }

    public function testMalformedDependencyTypeIsRejected(): void
    {
        $module = $this->createMock(Module::class);
        $module->method('id')->willReturn('invalid');
        $module->method('dependencies')->willReturn([123]);
        $module->expects(self::never())->method('register');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid dependency of module: invalid');
        Application::configure(__DIR__)->with($module)->declare();
    }

    /** @return iterable<string, array{list<array{string, list<string>}>, class-string<\Throwable>, string}> */
    public static function invalidGraphs(): iterable
    {
        yield 'duplicate' => [[['a', []], ['a', []]], LogicException::class, 'Duplicate module: a'];
        yield 'missing' => [[['a', ['b']]], LogicException::class, 'a -> b'];
        yield 'self' => [[['a', ['a']]], LogicException::class, 'a -> a'];
        yield 'repeat' => [[['a', ['b', 'b']], ['b', []]], LogicException::class, 'a -> b'];
        yield 'cycle' => [[['a', ['b']], ['b', ['c']], ['c', ['a']]], LogicException::class, 'a -> b -> c -> a'];
        yield 'empty id' => [[[' ', []]], InvalidArgumentException::class, 'Invalid module id'];
        yield 'empty dependency' => [[['a', ['']]], InvalidArgumentException::class, 'Invalid dependency'];
    }

    /** @param list<array{string, list<string>}> $graph
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('invalidGraphs')]
    public function testInvalidGraphsFailBeforeRegister(array $graph, string $exception, string $message): void
    {
        $builder = Application::configure(__DIR__);
        $calls = 0;
        $builder->with(new TestModule('valid', [], static function () use (&$calls): void {
            $calls++;
        }));
        foreach ($graph as [$id, $dependencies]) {
            $builder->with(new TestModule($id, $dependencies, static function () use (&$calls): void {
                $calls++;
            }));
        }
        $this->expectException($exception);
        $this->expectExceptionMessage($message);
        try {
            $builder->declare();
        } finally {
            self::assertSame(0, $calls);
        }
    }
}
