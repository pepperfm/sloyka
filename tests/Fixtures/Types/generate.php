<?php

declare(strict_types=1);

use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskData;
use Sloyka\Frontend\Inertia\InertiaRenderer;
use Sloyka\Frontend\Pages\PageRegistry;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Frontend\Vite\ViteConfig;
use Sloyka\Frontend\Vite\ViteResolver;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Routing\Dispatch\ArgumentValueResolver;
use Sloyka\Routing\Routes\RouteCollectionFactory;
use Sloyka\Routing\Routes\RouteRegistry;
use Sloyka\Routing\Url\UrlGenerator;
use Sloyka\Tests\Fixtures\Types\Fixture;
use Sloyka\Tests\Fixtures\Types\IndexProps;
use Sloyka\Tests\Fixtures\Types\ShowProps;
use Sloyka\Types\ContractGenerator;
use Sloyka\Types\Generation\GeneratedFiles;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$root = $argv[1] ?? throw new \InvalidArgumentException('Missing fixture root.');
$builder = Fixture::builder($root);
$snapshot = $builder->declare();
$generator = new ContractGenerator();
$files = $generator->generate($snapshot, Fixture::selection());
foreach ([
    'empty' => [],
    'static' => ['tasks.index'],
    'dynamic' => ['tasks.show', 'probe.slug'],
    'mixed' => ['tasks.index', 'tasks.show'],
] as $variant => $routes) {
    $source = $generator->generate($snapshot, new \Sloyka\Types\Exports\ExportSelection([], $routes))['routes'];
    if (file_put_contents($root . '/src/routes-' . $variant . '.ts', $source) !== strlen($source)) {
        throw new \LogicException('Cannot write route variant.');
    }
}
new GeneratedFiles()->synchronize($root, $files);
if (file_exists($root . '/storage') || file_exists($root . '/public')) {
    throw new \LogicException('Runtime files created during generation.');
}
$app = $builder->build();
$registry = $app->get(RouteRegistry::class);
$urls = $app->get(UrlGenerator::class);
$resolver = $app->get(ArgumentValueResolver::class);
$cases = [];
foreach ([
    ['tasks.index', [], 'GET'],
    ['tasks.store', [], 'POST'],
    ['tasks.show', ['id' => 1], 'GET'],
    ['tasks.complete', ['id' => 1], 'POST'],
    ['tasks.show', ['id' => 9007199254740991], 'GET'],
    ['probe.slug', ['slug' => 'A_z-09'], 'GET'],
] as [$name, $params, $method]) {
    $url = $urls->generate($name, $params);
    $request = Request::create($url, $method);
    $context = new RequestContext();
    $context->setMethod($method);
    $matched = new UrlMatcher(RouteCollectionFactory::create($registry), $context)->match($request->getPathInfo());
    if (($matched['_route'] ?? null) !== $name) {
        throw new \LogicException('Native route mismatch.');
    }
    $raw = [];
    foreach ($params as $key => $value) {
        if (!is_string($matched[$key] ?? null)) {
            throw new \LogicException('Native parameter missing.');
        }
        $raw[$key] = $matched[$key];
    }
    $resolver->enter($request, $raw);
    try {
        foreach ($params as $key => $value) {
            $argument = new ArgumentMetadata($key, is_int($value) ? 'int' : 'string', false, false, null);
            if (iterator_to_array($resolver->resolve($request, $argument)) !== [$value]) {
                throw new \LogicException('Native argument mismatch.');
            }
        }
    } finally {
        $resolver->leave($request);
    }
    $cases[] = [$name, (object) $params, $url];
}

$transport = new RequestTransport();
$renderer = new InertiaRenderer($app->get(PageRegistry::class), new ViteResolver(new ViteConfig($root . '/missing', devOrigin: 'http://127.0.0.1:45173')), $transport);
$request = Request::create('/tasks', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']);
$task = new TaskData(9007199254740991, 'Задача', '2026-01-01T00:00:00Z');

/**
 * @param array<string,string> $errors
 */
function props(InertiaRenderer $renderer, Request $request, PageResult $result, array $errors = [], ?string $csrf = null): string
{
    $response = $renderer->render($request, $result, $errors, $csrf);
    if ($response->getStatusCode() !== 200 || $response->headers->get('X-Inertia') !== 'true') {
        throw new \LogicException('Expected Inertia JSON.');
    }
    $page = json_decode((string) $response->getContent(), flags: JSON_THROW_ON_ERROR);
    if (!$page instanceof \stdClass || !($page->props ?? null) instanceof \stdClass) {
        throw new \LogicException('Expected JSON object props.');
    }
    return json_encode($page->props, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
$transport->enter($request);
try {
    $index = props($renderer, $request, new PageResult('Tasks/Index', new IndexProps([$task])), [], 'fixture');
    $empty = props($renderer, $request, new PageResult('Tasks/Index', new IndexProps([])), ['title' => 'Required'], 'fixture');
    $show = props($renderer, $request, new PageResult('Tasks/Show', new ShowProps($task)), [], 'fixture');
} finally {
    $transport->leave($request);
}
$input = CreateTaskInput::validate(' title ');
if (!$input instanceof CreateTaskInput) {
    throw new \LogicException('Expected validated fixture.');
}
$source = "import type { PageMap } from './generated/pages';\n";
$source .= "import type { CreateTaskWire } from './generated/contracts';\n";
$source .= 'export const oracle = ' . json_encode($cases, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . " as const;\n";
$source .= 'export const index = ' . $index . " satisfies PageMap['Tasks/Index'];\n";
$source .= 'export const empty = ' . $empty . " satisfies PageMap['Tasks/Index'];\n";
$source .= 'export const show = ' . $show . " satisfies PageMap['Tasks/Show'];\n";
$source .= 'export const wire = ' . json_encode(['title' => $input->title], JSON_THROW_ON_ERROR) . " satisfies CreateTaskWire;\n";
if (file_put_contents($root . '/src/oracle.ts', $source) !== strlen($source)) {
    throw new \LogicException('Cannot write fixture oracle.');
}
