<?php

declare(strict_types=1);

namespace Example\Tasks;

use Sloyka\Frontend\PagePropsContract;

/*
 * Публичный контракт страницы Tasks/Index.
 */
final readonly class IndexProps implements PagePropsContract
{
    /**
     * @param list<TaskData> $tasks
     */
    public function __construct(public array $tasks)
    {
    }

    /**
     * @return array{tasks: list<array{id: int, title: string, created_at: string, completed: bool}>}
     */
    public function toArray(): array
    {
        return ['tasks' => array_map(static fn(TaskData $task): array => $task->toArray(), $this->tasks)];
    }
}
