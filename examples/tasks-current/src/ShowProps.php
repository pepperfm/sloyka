<?php

declare(strict_types=1);

namespace Example\Tasks;

use Sloyka\Frontend\PagePropsContract;

/*
 * Публичный контракт страницы Tasks/Show.
 */
final readonly class ShowProps implements PagePropsContract
{
    public function __construct(public TaskData $task)
    {
    }

    /**
     * @return array{task: array{id: int, title: string, created_at: string, completed: bool}}
     */
    public function toArray(): array
    {
        return ['task' => $this->task->toArray()];
    }
}
