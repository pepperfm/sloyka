<?php

declare(strict_types=1);

namespace Example\Tasks;

use LogicException;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/** Прикладное хранилище, без собственного repository API и session singleton. */
final class TaskStore
{
    private const string KEY = 'tasks.items';

    /** @return list<TaskData> */
    public function all(SessionInterface $session): array
    {
        $rows = $session->get(self::KEY, []);
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new LogicException('Invalid task storage.');
        }
        $tasks = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row) || ($row['id'] ?? null) !== $index + 1
                || !is_string($row['title'] ?? null) || ($row['completed'] ?? null) !== false
            ) {
                throw new LogicException('Invalid task record.');
            }
            $tasks[] = new TaskData($index + 1, $row['title']);
        }

        return $tasks;
    }

    public function find(SessionInterface $session, int $id): ?TaskData
    {
        return $id > 0 ? ($this->all($session)[$id - 1] ?? null) : null;
    }

    public function create(SessionInterface $session, CreateTaskInput $input): TaskData
    {
        $tasks = $this->all($session);
        $task = new TaskData(count($tasks) + 1, $input->title);
        $tasks[] = $task;
        $session->set(self::KEY, array_map(static fn (TaskData $item): array => $item->toArray(), $tasks));

        return $task;
    }
}
