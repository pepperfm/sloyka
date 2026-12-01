<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskApplication;
use Example\Tasks\TaskController;
use Example\Tasks\TaskPageRenderer;
use Example\Tasks\TaskStore;
use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Http\Transport\RequestTransport;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

$root = $argv[1] ?? throw new \InvalidArgumentException('Missing Tasks root.');
require $root . '/vendor/autoload.php';
require dirname(__DIR__) . '/Database/owned-tasks.php';

$app = TaskApplication::configure($root, devOrigin: 'http://127.0.0.1:45173')->build();
$controller = $app->get(TaskController::class);
$store = $app->get(TaskStore::class);
$transport = $app->get(RequestTransport::class);
$renderer = $app->get(TaskPageRenderer::class);
$session = new Session(new MockArraySessionStorage());
$session->start();

/* Используем реальные controller, adapter и Inertia JSON, но только fixture session. */
function render(
    TaskPageRenderer $renderer,
    RequestTransport $transport,
    Request $request,
    PageResult $result,
): string {
    $transport->enter($request);
    try {
        $response = $renderer->resolve($request, $result);
        if ($response === null || $response->getStatusCode() !== 200 || $response->headers->get('X-Inertia') !== 'true') {
            throw new \LogicException('Expected actual Tasks page JSON.');
        }
        $page = json_decode((string) $response->getContent(), flags: JSON_THROW_ON_ERROR);
        if (!$page instanceof \stdClass || !($page->props ?? null) instanceof \stdClass || $page->component !== $result->component) {
            throw new \LogicException('Invalid Tasks JSON envelope.');
        }
        if (in_array($result->component, ['Tasks/Index', 'Tasks/Show'], true)) {
            if (!is_string($page->props->csrf ?? null) || $page->props->csrf === '') {
                throw new \LogicException('Missing CSRF on task page.');
            }
            /* Never store the actual session token in TypeScript artifacts. */
            $page->props->csrf = 'fixture';
        } elseif (property_exists($page->props, 'csrf')) {
            throw new \LogicException('Unexpected CSRF on unknown page.');
        }

        return json_encode($page->props, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } finally {
        $transport->leave($request);
    }
}

try {
    verifyOwnedTasks($app->get(Connection::class));
    $indexRequest = Request::create('/tasks', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']);
    $indexRequest->attributes->set('_route', 'tasks.index');
    $indexRequest->setSession($session);
    $empty = render($renderer, $transport, $indexRequest, $controller->index());
    $input = CreateTaskInput::validate(' Задача ');
    if (!$input instanceof CreateTaskInput) {
        throw new \LogicException('Invalid fixture input.');
    }
    $store->create($input);
    $index = render($renderer, $transport, $indexRequest, $controller->index());
    $showRequest = Request::create('/tasks/1', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']);
    $showRequest->attributes->set('_route', 'tasks.show');
    $showRequest->setSession($session);
    $result = $controller->show(1);
    if (!$result instanceof PageResult) {
        throw new \LogicException('Expected existing task.');
    }
    $show = render($renderer, $transport, $showRequest, $result);
    echo "import type { PageMap } from './generated/pages';\n";
    echo 'export const empty = ' . $empty . " satisfies PageMap['Tasks/Index'];\n";
    echo 'export const index = ' . $index . " satisfies PageMap['Tasks/Index'];\n";
    echo 'export const show = ' . $show . " satisfies PageMap['Tasks/Show'];\n";
} finally {
    $app->get(ConnectionLifecycle::class)->close();
}
