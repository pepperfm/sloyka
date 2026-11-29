<?php

declare(strict_types=1);

namespace Example\Tasks;

use Framework\Frontend\Page;
use Framework\Frontend\PageRedirect;
use Framework\Frontend\PageResult;
use Framework\Http\ErrorMapper;
use Framework\Routing\UrlGenerator;
use Framework\Session\FlashErrors;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class TaskController
{
    public function __construct(
        private TaskStore $store,
        private UrlGenerator $urls,
        private PageRedirect $redirect,
        private FlashErrors $errors,
    ) {
    }

    public function index(Request $request): PageResult
    {
        $tasks = [];
        foreach ($this->store->all($request->getSession()) as $task) {
            $tasks[] = $task->toArray() + ['url' => $this->urls->generate('tasks.show', ['id' => $task->id])];
        }

        return Page::render('Tasks/Index', ['tasks' => $tasks, 'action' => $this->urls->generate('tasks.store')]);
    }

    public function show(Request $request, int $id): PageResult|Response
    {
        $task = $this->store->find($request->getSession(), $id);

        return $task === null ? ErrorMapper::response(404) : Page::render('Tasks/Show', [
            'task' => $task->toArray(),
            'backUrl' => $this->urls->generate('tasks.index'),
        ]);
    }

    public function create(Request $request): Response
    {
        $payload = self::payload($request);
        if ($payload instanceof Response) {
            return $payload;
        }
        $input = CreateTaskInput::validate($payload['title'] ?? null);
        if (is_array($input)) {
            $this->errors->put($request, 'tasks.index', $input);
        } else {
            $this->store->create($request->getSession(), $input);
            $this->errors->clear($request, 'tasks.index');
        }

        return $this->redirect->toRoute('tasks.index');
    }

    /** @return array<array-key, mixed>|Response Unknown fields are ignored, never merged with query. */
    private static function payload(Request $request): array|Response
    {
        $type = strtolower(trim(explode(';', $request->headers->get('Content-Type') ?? '', 2)[0]));
        if ($type === 'application/x-www-form-urlencoded') {
            return $request->request->all();
        }
        if ($type !== 'application/json') {
            return ErrorMapper::response(415);
        }
        try {
            $raw = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ErrorMapper::response(400);
        }

        return $raw instanceof stdClass ? get_object_vars($raw) : ErrorMapper::response(400);
    }
}
