<?php

declare(strict_types=1);

namespace App;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/*
 * Прикладные SQL-операции, без session state и дополнительного repository API.
 */
final readonly class TaskStore
{
    private const string COLUMNS = 'id, title, completed, created_at';

    public function __construct(private Connection $db)
    {
    }

    /**
     * @return list<TaskData>
     */
    public function all(): array
    {
        return array_map(self::map(...), $this->db->fetchAllAssociative('SELECT ' . self::COLUMNS . ' FROM tasks ORDER BY id ASC'));
    }

    public function find(int $id): ?TaskData
    {
        if (!self::validId($id)) {
            return null;
        }
        $row = $this->db->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM tasks WHERE id = :id', ['id' => $id], ['id' => ParameterType::INTEGER]);

        return $row === false ? null : self::map($row);
    }

    public function create(CreateTaskInput $input): TaskData
    {
        $row = $this->db->fetchAssociative(
            'INSERT INTO tasks (title) VALUES (:title) RETURNING ' . self::COLUMNS,
            ['title' => $input->title],
            ['title' => ParameterType::STRING],
        );

        return self::map($row === false ? throw new \LogicException('Missing inserted task.') : $row);
    }

    public function complete(int $id): bool
    {
        if (!self::validId($id)) {
            return false;
        }

        /* UPDATE locks the row and returns it even if already completed. */
        return $this->db->fetchOne(
            'UPDATE tasks SET completed = TRUE WHERE id = :id RETURNING id',
            ['id' => $id],
            ['id' => ParameterType::INTEGER],
        ) !== false;
    }

    private static function validId(int $id): bool
    {
        return $id > 0 && $id <= 9007199254740991;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function map(array $row): TaskData
    {
        $rawId = $row['id'] ?? null;
        $id = is_int($rawId) ? $rawId : (is_string($rawId) && preg_match('/^[1-9][0-9]*$/D', $rawId) === 1 ? filter_var($rawId, FILTER_VALIDATE_INT) : false);
        if (
            !is_int($id)
            || !self::validId($id)
            || !is_string($row['title'] ?? null)
            || !is_bool($row['completed'] ?? null)
            || !is_string($row['created_at'] ?? null)
        ) {
            throw new \LogicException('Invalid task record.');
        }
        $date = new \DateTimeImmutable($row['created_at']);

        return new TaskData($id, $row['title'], $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'), $row['completed']);
    }
}
