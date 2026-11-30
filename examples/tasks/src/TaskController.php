<?php

declare(strict_types=1);

namespace Example\Tasks;

use Framework\Frontend\Page;
use Framework\Frontend\PageRedirect;
use Framework\Frontend\PageResult;
use Framework\Http\ErrorMapper;
use Framework\Session\FlashErrors;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class TaskController
{
    public function __construct(
        private TaskStore $store,
        private PageRedirect $redirect,
        private FlashErrors $errors,
    ) {
    }

    public function index(): PageResult
    {
        return Page::render('Tasks/Index', new IndexProps($this->store->all()));
    }

    public function show(int $id): PageResult|Response
    {
        $task = $this->store->find($id);

        return $task === null ? ErrorMapper::response(404) : Page::render('Tasks/Show', new ShowProps($task));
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
            $this->store->create($input);
            $this->errors->clear($request, 'tasks.index');
        }

        return $this->redirect->toRoute('tasks.index');
    }

    public function complete(int $id): Response
    {
        return $this->store->complete($id)
            ? $this->redirect->toRoute('tasks.show', ['id' => $id])
            : ErrorMapper::response(404);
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
