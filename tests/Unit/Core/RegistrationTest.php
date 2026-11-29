<?php

declare(strict_types=1);

namespace Framework\Tests\Unit\Core;

use Framework\Core\Application;
use Framework\Core\ApplicationBuilder;
use Framework\Core\Registration;
use Framework\Tests\Fixtures\Core\TestModule;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class RegistrationTest extends TestCase
{
    private function base(): TestModule
    {
        return new TestModule('base', [], static function (Registration $r): void {
            $r->define('key', 'secret-value');
        });
    }

    public function testExplicitOverridesAndSafeProvenance(): void
    {
        $other = new TestModule('other', ['base'], static function (Registration $r): void {
            $r->override('key', 'base', 'module-value');
        });
        $builder = Application::configure(__DIR__)->with($other, $this->base())
            ->override('key', 'other', 'user-value');
        $snapshot = $builder->declare();
        self::assertSame([
            ['id' => 'key', 'owner' => ApplicationBuilder::USER_OWNER, 'overrides' => 'other'],
        ], $snapshot->bindings);
        self::assertStringNotContainsString('secret-value', print_r($snapshot, true));
        self::assertStringNotContainsString('user-value', print_r($snapshot, true));
        self::assertSame('user-value', $builder->build()->get('key'));
    }

    /** @return iterable<string, array{list<string>, ?string, string, string}> */
    public static function invalidBindings(): iterable
    {
        yield 'duplicate' => [['base'], null, 'key', 'Duplicate binding'];
        yield 'unrelated' => [[], 'base', 'key', 'Invalid override'];
        yield 'wrong owner' => [['base'], 'wrong', 'key', 'Invalid override'];
        yield 'unknown target' => [['base'], 'base', 'missing', 'Invalid override'];
    }

    /** @param list<string> $dependencies */
    #[DataProvider('invalidBindings')]
    public function testInvalidBindingDeclarations(array $dependencies, ?string $owner, string $id, string $message): void
    {
        $other = new TestModule('other', $dependencies, static function (Registration $r) use ($owner, $id): void {
            if ($owner === null) {
                $r->define($id, 'other');
            } else {
                $r->override($id, $owner, 'other');
            }
        });
        $builder = Application::configure(__DIR__)->with($this->base(), $other);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        $builder->declare();
    }

    public function testWriterCannotBeReusedAndMetadataIsCopied(): void
    {
        $writer = null;
        $value = 'initial';
        $module = new TestModule('base', [], static function (Registration $r) use (&$writer, &$value): void {
            $writer = $r;
            $r->metadata('example', ['nested' => ['value' => &$value]]);
        });
        $builder = Application::configure(__DIR__)->with($module);
        $snapshot = $builder->declare();
        $value = 'changed';
        self::assertSame([['owner' => 'base', 'key' => 'example', 'value' => ['nested' => ['value' => 'initial']]]], $snapshot->metadata);
        self::assertInstanceOf(Registration::class, $writer);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Registration is closed');
        $writer->define('late', 'value');
    }

    public function testBuilderRejectsLateModules(): void
    {
        $builder = Application::configure(__DIR__);
        $builder->declare();
        $this->expectException(LogicException::class);
        $builder->with($this->base());
    }

    public function testMetadataRejectsObjects(): void
    {
        $module = new TestModule('base', [], static function (Registration $r): void {
            $r->metadata('example', ['object' => new stdClass()]);
        });
        $this->expectException(InvalidArgumentException::class);
        Application::configure(__DIR__)->with($module)->declare();
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenIds(): iterable
    {
        yield 'container' => [\DI\Container::class];
        yield 'psr' => [\Psr\Container\ContainerInterface::class];
        yield 'factory' => [\DI\FactoryInterface::class];
        yield 'invoker' => [\Invoker\InvokerInterface::class];
        yield 'wildcard' => ['Example\\*'];
    }

    #[DataProvider('forbiddenIds')]
    public function testForbiddenBindingIds(string $id): void
    {
        $module = new TestModule('base', [], static function (Registration $r) use ($id): void {
            $r->define($id, 'replacement');
        });
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($id);
        Application::configure(__DIR__)->with($module)->declare();
    }

    #[DataProvider('forbiddenIds')]
    public function testForbiddenUserOverrideIds(string $id): void
    {
        $builder = Application::configure(__DIR__)->with($this->base())
            ->override($id, 'base', 'replacement');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($id);
        $builder->declare();
    }

    public function testLateOverrideIsRejected(): void
    {
        $builder = Application::configure(__DIR__)->with($this->base());
        $builder->declare();
        $this->expectException(LogicException::class);
        $builder->override('key', 'base', 'late');
    }

    public function testDuplicateMetadataIsRejected(): void
    {
        $module = new TestModule('base', [], static function (Registration $r): void {
            $r->metadata('example', []);
            $r->metadata('example', []);
        });
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Duplicate metadata');
        Application::configure(__DIR__)->with($module)->declare();
    }

    public function testWriterClosesOnFailedRegistration(): void
    {
        $writer = null;
        $module = new TestModule('base', [], static function (Registration $r) use (&$writer): void {
            $writer = $r;
            throw new LogicException('registration failed');
        });
        $builder = Application::configure(__DIR__)->with($module);
        try {
            $builder->declare();
            self::fail('Expected registration failure.');
        } catch (LogicException $e) {
            self::assertSame('registration failed', $e->getMessage());
        }

        self::assertInstanceOf(Registration::class, $writer);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Registration is closed');
        $writer->metadata('late', []);
    }
}
