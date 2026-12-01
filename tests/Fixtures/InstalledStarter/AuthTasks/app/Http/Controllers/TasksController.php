<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTO\TaskData;
use App\DTO\TasksProps;
use Doctrine\DBAL\Connection;
use Sloyka\Auth\Auth;
use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageNavigation;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Session\Csrf\CsrfTokens;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class TasksController
{
    private const string MUTATION = 'tasks.mutate';

    public function __construct(private Connection $db, private Auth $auth, private CsrfTokens $csrf)
    {
    }

    public function index(Request $request): PageResult
    {
        $owner = $this->owner($request);
        $tasks = $this->db->fetchAllAssociative('SELECT id, title, completed FROM tasks WHERE owner_id = ? ORDER BY id', [$owner]);

        $data = [];
        foreach ($tasks as $task) {
            if (
                !is_int($task['id'] ?? null)
                || !is_string($task['title'] ?? null)
                || !is_bool($task['completed'] ?? null)
            ) {
                throw new \LogicException('Invalid fixture task.');
            }
            $data[] = new TaskData($task['id'], $task['title'], $task['completed']);
        }

        return Page::render('Tasks', new TasksProps(
            $owner,
            $data,
            $this->csrf->issue($request, self::MUTATION),
            $this->csrf->issue($request, Auth::LOGOUT),
        ));
    }

    public function show(Request $request, int $id): Response
    {
        $task = $this->db->fetchAssociative('SELECT id, title, completed FROM tasks WHERE id::text = ? AND owner_id = ?', [(string) $id, $this->owner($request)]);

        return $task === false ? new Response('Not Found', 404) : new JsonResponse($task);
    }

    public function create(Request $request): PageNavigation|Response
    {
        if (!$this->csrf->isValid($request, self::MUTATION)) {
            return new Response('Forbidden', 403);
        }
        $title = $request->getPayload()->all()['title'] ?? null;
        if (!is_string($title) || trim($title) === '' || mb_strlen($title) > 120) {
            return new Response('Invalid title', 422);
        }
        $this->db->executeStatement('INSERT INTO tasks (owner_id, title) VALUES (?, ?)', [$this->owner($request), $title]);

        return toRoute('tasks.index')->flash('message', 'Task created');
    }

    public function complete(Request $request, int $id): PageNavigation|Response
    {
        if (!$this->csrf->isValid($request, self::MUTATION)) {
            return new Response('Forbidden', 403);
        }
        $changed = $this->db->executeStatement('UPDATE tasks SET completed = TRUE WHERE id::text = ? AND owner_id = ?', [(string) $id, $this->owner($request)]);

        return (int) $changed === 1 ? toRoute('tasks.index') : new Response('Not Found', 404);
    }

    private function owner(Request $request): string
    {
        return $this->auth->user($request)?->authId() ?? throw new \LogicException('Authenticated route required.');
    }
}
