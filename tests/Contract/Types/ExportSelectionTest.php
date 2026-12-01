<?php

declare(strict_types=1);

namespace Sloyka\Tests\Contract\Types;

use Sloyka\Types\Exports\ExportSelection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExportSelectionTest extends TestCase
{
    /**
     * @param array<array-key, mixed> $types
     * @param array<array-key, mixed> $routes
     * @param array<array-key, mixed> $pages
     */
    #[DataProvider('provideRejectsInvalidConfigurationCases')]
    public function testRejectsInvalidConfiguration(array $types, array $routes, array $pages): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ExportSelection($types, $routes, $pages);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, array<array-key, mixed>, array<array-key, mixed>}>
     */
    public static function provideRejectsInvalidConfigurationCases(): iterable
    {
        yield 'non-list types' => [['named' => ['class' => 'Dto', 'name' => 'Dto']], [], []];
        yield 'non-array type' => [['Dto'], [], []];
        yield 'missing name' => [[['class' => 'Dto']], [], []];
        yield 'extra type key' => [[['class' => 'Dto', 'name' => 'Dto', 'extra' => true]], [], []];
        yield 'numeric name' => [[['class' => 'Dto', 'name' => 42]], [], []];
        yield 'empty class' => [[['class' => '', 'name' => 'Dto']], [], []];
        yield 'non-list routes' => [[], ['named' => 'tasks.index'], []];
        yield 'numeric route' => [[], [42], []];
        yield 'blank route' => [[], [' '], []];
        yield 'non-list pages' => [[], [], ['named' => ['component' => 'Tasks/Index', 'csrf' => true]]];
        yield 'non-array page' => [[], [], ['Tasks/Index']];
        yield 'missing csrf' => [[], [], [['component' => 'Tasks/Index']]];
        yield 'string csrf' => [[], [], [['component' => 'Tasks/Index', 'csrf' => 'false']]];
        yield 'integer csrf' => [[], [], [['component' => 'Tasks/Index', 'csrf' => 0]]];
        yield 'null csrf' => [[], [], [['component' => 'Tasks/Index', 'csrf' => null]]];
        yield 'numeric component' => [[], [], [['component' => 42, 'csrf' => true]]];
        yield 'empty component' => [[], [], [['component' => '', 'csrf' => true]]];
        yield 'extra page key' => [[], [], [['component' => 'Tasks/Index', 'csrf' => true, 'extra' => true]]];
    }

    public function testBooleanPolicyAndEmptySelectionAreAccepted(): void
    {
        $selection = new ExportSelection([], [], [['component' => 'Tasks/Show', 'csrf' => false]]);
        $this->assertFalse($selection->pages[0]['csrf']);
        $this->assertSame([], new ExportSelection([], [])->pages);
    }
}
