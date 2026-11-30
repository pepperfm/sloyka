<?php

declare(strict_types=1);

namespace M3\Probe;

use Example\Tasks\TaskData;
use Framework\Frontend\PageProps;

/** Предлагаемый минимальный профиль после перехода на typed routes. */
final readonly class WireIndex implements PageProps
{
    /** @param list<TaskData> $tasks */
    public function __construct(public array $tasks)
    {
    }

    /** @return array{tasks: list<array{id: int, title: string, completed: bool}>} */
    public function toArray(): array
    {
        return ['tasks' => array_map(static fn (TaskData $task): array => $task->toArray(), $this->tasks)];
    }
}

final readonly class WireShow implements PageProps
{
    public function __construct(public TaskData $task, private string $privateValue = 'fixture-private')
    {
    }

    public function hasPrivateValue(): bool
    {
        return $this->privateValue !== '';
    }

    /** @return array{task: array{id: int, title: string, completed: bool}} */
    public function toArray(): array
    {
        return ['task' => $this->task->toArray()];
    }
}

/** Несовпадение имени поля не выводится из произвольного PHP-метода. */
final readonly class Mismatched implements PageProps
{
    public function __construct(public string $title)
    {
    }

    /** @return array{label: string} */
    public function toArray(): array
    {
        return ['label' => $this->title];
    }
}

/** PHPDoc описывает list<string>, но фактический export намеренно неверен. */
final readonly class DocMismatch implements PageProps
{
    /** @param list<string> $values */
    public function __construct(public array $values)
    {
    }

    /** @return array{values: list<int>} */
    public function toArray(): array
    {
        return ['values' => [1]];
    }
}
