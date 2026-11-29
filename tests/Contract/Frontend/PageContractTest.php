<?php

declare(strict_types=1);

namespace Framework\Tests\Contract\Frontend;

use Framework\Frontend\Page;
use Framework\Tests\Fixtures\Frontend\ExampleProps;
use Framework\Frontend\PageRegistry;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageContractTest extends TestCase
{
    public function testSnapshotAndRegistryContract(): void
    {
        $title = 'before';
        $nested = ['title' => &$title];
        $props = ['nested' => &$nested];
        $page = Page::render('Tasks/Show', $props);
        $title = 'after';
        $nested['extra'] = 1;
        self::assertSame(['nested' => ['title' => 'before']], $page->props);

        $registry = new PageRegistry();
        $registry->add('Tasks/Show');
        $registry->add('Tasks/Index', ExampleProps::class);
        $registry->freeze();
        $registry->assertPage($page);
        $registry->assertPage(Page::render('Tasks/Index', new ExampleProps()));
        self::assertSame([
            ['component' => 'Tasks/Show', 'propsClass' => null],
            ['component' => 'Tasks/Index', 'propsClass' => ExampleProps::class],
        ], $registry->metadata());
        $this->expectException(LogicException::class);
        $registry->add('Late');
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidValues(): iterable
    {
        yield 'nonfinite' => [INF];
        yield 'nan' => [NAN];
        yield 'unsafe integer' => [9007199254740992];
        yield 'invalid UTF8' => ["\xff"];
        yield 'sparse' => [[1 => 'x']];
        yield 'mixed map' => [[0 => 'x', 'a' => 1]];
        yield 'object' => [new \stdClass()];
        $recursive = [];
        $recursive['self'] = &$recursive;
        yield 'recursive' => [$recursive];
        yield 'depth' => [array_reduce(range(1, 34), static fn (mixed $v): array => [$v], 'deep')];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsUnsupportedProps(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        Page::render('Tasks/Show', ['value' => $value]);
    }

    public function testReservedPropsCannotBeSupplied(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Page::render('Tasks/Show', ['errors' => []]);
    }

    public function testDuplicatePageRejected(): void
    {
        $registry = new PageRegistry();
        $registry->add('Tasks/Show');
        $this->expectException(InvalidArgumentException::class);
        $registry->add('Tasks/Show');
    }
}
