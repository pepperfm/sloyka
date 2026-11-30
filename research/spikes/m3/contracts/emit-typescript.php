<?php

declare(strict_types=1);

use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskData;
use Framework\Frontend\InertiaRenderer;
use Framework\Frontend\PageRegistry;
use Framework\Frontend\PageResult;
use Framework\Frontend\ViteConfig;
use Framework\Frontend\ViteResolver;
use Framework\Http\RequestTransport;
use M3\Probe\DocMismatch;
use M3\Probe\Mismatched;
use M3\Probe\WireIndex;
use M3\Probe\WireShow;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
require __DIR__ . '/WireContracts.php';

$registry = new PageRegistry();
(require __DIR__ . '/pages.php')($registry);
$registry->add('Mismatch', Mismatched::class);
$registry->add('DocMismatch', DocMismatch::class);
$registry->freeze();
$transport = new RequestTransport();
$renderer = new InertiaRenderer($registry, new ViteResolver(new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173')), $transport);
$request = Request::create('/tasks', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']);
$task = new TaskData(9007199254740991, 'Задача');

/** @param array<string, string> $errors */
function props(InertiaRenderer $renderer, Request $request, PageResult $result, array $errors = [], ?string $csrf = null): string
{
    $response = $renderer->render($request, $result, $errors, $csrf);
    if ($response->getStatusCode() !== 200 || $response->headers->get('X-Inertia') !== 'true') {
        throw new LogicException('Expected Inertia JSON response.');
    }
    $page = json_decode((string) $response->getContent(), flags: JSON_THROW_ON_ERROR);
    if (!$page instanceof stdClass || !($page->props ?? null) instanceof stdClass) {
        throw new LogicException('Expected JSON object props.');
    }
    return json_encode($page->props, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}

$transport->enter($request);
try {
    $index = props($renderer, $request, new PageResult('Tasks/Index', new WireIndex([$task])), [], 'fixture');
    $empty = props($renderer, $request, new PageResult('Tasks/Index', new WireIndex([])), ['title' => 'Required'], 'fixture');
    $showDto = new WireShow($task);
    if (!$showDto->hasPrivateValue()) {
        throw new LogicException('Expected private fixture.');
    }
    $show = props($renderer, $request, new PageResult('Tasks/Show', $showDto));
    if (str_contains($show, 'fixture-private')) {
        throw new LogicException('Private value leaked.');
    }
    $docMismatch = props($renderer, $request, new PageResult('DocMismatch', new DocMismatch(['x'])));
    $mismatch = props($renderer, $request, new PageResult('Mismatch', new Mismatched('x')));
} finally {
    $transport->leave($request);
}
$input = CreateTaskInput::validate(' title ');
if (!$input instanceof CreateTaskInput) {
    throw new LogicException('Expected validated input.');
}

echo "import type { WireIndex, WireShow, TaskData, CreateTaskInput, Mismatched, DocMismatch } from './wire-contracts';\n";
echo "type Protocol = { errors: Partial<Record<string, string>> };\n";
echo "function checkErrors(props: Protocol): string {\n";
echo "  // @ts-expect-error missing error key is possible\n";
echo "  props.errors.title.trim();\n";
echo "  return props.errors.title?.trim() ?? '';\n";
echo "}\nvoid checkErrors;\n";
echo "type IndexPage = WireIndex & Protocol & { csrf: string };\n";
echo "const index = " . $index . " satisfies IndexPage;\n";
echo "const empty = " . $empty . " satisfies IndexPage;\n";
echo "const show = " . $show . " satisfies WireShow & Protocol;\n";
echo "const input = " . json_encode(['title' => $input->title], JSON_THROW_ON_ERROR) . " satisfies CreateTaskInput;\n";
echo "const task: TaskData = show.task;\n";
if (($argv[1] ?? '') === 'negative') {
    echo "const mismatch = " . $mismatch . " satisfies Mismatched & Protocol;\n";
    echo "const docMismatch = " . $docMismatch . " satisfies DocMismatch & Protocol;\n";
    echo "void [mismatch, docMismatch];\n";
}
echo "void [index, empty, show, input, task];\n";
