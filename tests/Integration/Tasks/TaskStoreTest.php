<?php

declare(strict_types=1);

namespace Framework\Tests\Integration\Tasks;

use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class TaskStoreTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function invalidTitles(): iterable
    {
        yield 'null' => [null];
        yield 'list' => [[]];
        yield 'map' => [['title' => 'x']];
        yield 'number' => [42];
        yield 'bool' => [false];
        yield 'empty' => [''];
        yield 'whitespace' => ["  \t\n"];
        yield 'invalid UTF-8' => ["\xff"];
        yield '201 Unicode characters' => [str_repeat('я', 201)];
    }

    #[DataProvider('invalidTitles')]
    public function testInvalidRawValues(mixed $value): void
    {
        $input = CreateTaskInput::validate($value);
        self::assertIsArray($input);
        self::assertNotSame('', $input['title']);
    }

    public function testStoreUsesOnlyExplicitScalarsAndIndependentSession(): void
    {
        $input = CreateTaskInput::validate('  ' . str_repeat('я', 200) . ' ');
        self::assertInstanceOf(CreateTaskInput::class, $input);
        self::assertSame(str_repeat('я', 200), $input->title);
        $a = new Session(new MockArraySessionStorage());
        $b = new Session(new MockArraySessionStorage());
        $store = new TaskStore();
        self::assertSame([], $store->all($a));
        $first = $store->create($a, $input);
        $second = $store->create($a, $input);
        self::assertSame(1, $first->id);
        self::assertSame(2, $second->id);
        self::assertSame($second->toArray(), $store->find($a, 2)?->toArray());
        self::assertNull($store->find($a, 3));
        self::assertSame([], $store->all($b));
        self::assertSame([$first->toArray(), $second->toArray()], $a->get('tasks.items'));
        $a->invalidate();
        self::assertSame([], $store->all($a));
    }
}
