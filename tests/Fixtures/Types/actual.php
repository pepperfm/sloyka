<?php

declare(strict_types=1);

use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskApplication;
use Example\Tasks\TaskController;
use Example\Tasks\TaskPageRenderer;
use Example\Tasks\TaskStore;
use Framework\Frontend\PageResult;
use Framework\Http\RequestTransport;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

$root = $argv[1] ?? throw new InvalidArgumentException('Missing Tasks root.');
require $root . '/vendor/autoload.php';

$app = TaskApplication::configure($root, devOrigin: 'http://127.0.0.1:45173')->build();
$controller = $app->get(TaskController::class);
$store = $app->get(TaskStore::class);
$transport = $app->get(RequestTransport::class);
$renderer = $app->get(TaskPageRenderer::class);
$session = new Session(new MockArraySessionStorage());
$session->start();

/** Используем реальные controller, adapter и Inertia JSON, но только fixture session. */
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
            throw new LogicException('Expected actual Tasks page JSON.');
        }
        $page = json_decode((string) $response->getContent(), flags: JSON_THROW_ON_ERROR);
        if (!$page instanceof stdClass || !($page->props ?? null) instanceof stdClass || $page->component !== $result->component) {
            throw new LogicException('Invalid Tasks JSON envelope.');
        }
        if ($result->component === 'Tasks/Index') {
            if (!is_string($page->props->csrf ?? null) || $page->props->csrf === '') {
                throw new LogicException('Missing CSRF on index.');
            }
            // Never store the actual session token in TypeScript artifacts.
            $page->props->csrf = 'fixture';
        } elseif (property_exists($page->props, 'csrf')) {
            throw new LogicException('Unexpected CSRF on show.');
        }

        return json_encode($page->props, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } finally {
        $transport->leave($request);
    }
}

$indexRequest = Request::create('/tasks', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']);
$indexRequest->attributes->set('_route', 'tasks.index');
$indexRequest->setSession($session);
$empty = render($renderer, $transport, $indexRequest, $controller->index($indexRequest));
$input = CreateTaskInput::validate(' Задача ');
if (!$input instanceof CreateTaskInput) {
    throw new LogicException('Invalid fixture input.');
}
$store->create($session, $input);
$index = render($renderer, $transport, $indexRequest, $controller->index($indexRequest));
$showRequest = Request::create('/tasks/1', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']);
$showRequest->attributes->set('_route', 'tasks.show');
$showRequest->setSession($session);
$result = $controller->show($showRequest, 1);
if (!$result instanceof PageResult) {
    throw new LogicException('Expected existing task.');
}
$show = render($renderer, $transport, $showRequest, $result);
echo "import type { PageMap } from './generated/pages';\n";
echo 'export const empty = ' . $empty . " satisfies PageMap['Tasks/Index'];\n";
echo 'export const index = ' . $index . " satisfies PageMap['Tasks/Index'];\n";
echo 'export const show = ' . $show . " satisfies PageMap['Tasks/Show'];\n";
