<?php

declare(strict_types=1);

use Example\Tasks\TaskData;
use Framework\Frontend\InertiaRenderer;
use Framework\Frontend\PageRegistry;
use Framework\Frontend\PageResult;
use Framework\Frontend\PropsSerializer;
use Framework\Frontend\ViteConfig;
use Framework\Frontend\ViteResolver;
use Framework\Http\RequestTransport;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
require __DIR__ . '/WireProbe.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$probe = new WireProbe([new TaskData(1, 'Задача')], null, 'private-sentinel');
$result = new PageResult('Probe', $probe);
check($probe->hasPrivateValue(), 'Private fixture must be populated.');
$registry = new PageRegistry();
$registry->add('Probe', WireProbe::class);
$registry->freeze();
$transport = new RequestTransport();
$renderer = new InertiaRenderer($registry, new ViteResolver(new ViteConfig('/missing', devOrigin: 'http://127.0.0.1:45173')), $transport);
$request = Request::create('/probe', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'dev']);
$transport->enter($request);
try {
    $response = $renderer->render($request, $result);
    $optional = $renderer->render($request, new PageResult('Probe', new WireProbe([], null, 'private-sentinel', true)));
    $withCsrf = $renderer->render($request, $result, ['title' => 'Required'], 'fixture-token');
} finally {
    $transport->leave($request);
}
$json = (string) $response->getContent();
check($response->getStatusCode() === 200 && $response->headers->get('X-Inertia') === 'true', 'Inertia response mismatch.');
check($result->propsClass === WireProbe::class, 'PageResult lost DTO identity.');
check(json_decode($json, true, flags: JSON_THROW_ON_ERROR) === [
    'component' => 'Probe',
    'props' => [
        'tasks' => [['id' => 1, 'title' => 'Задача', 'completed' => false]],
        'nullable' => null,
        'emptyList' => [],
        'map' => ['a' => true],
        'state' => 'open',
        'safeMin' => -9007199254740991,
        'safeMax' => 9007199254740991,
        'ratio' => 1.25,
        'decimal' => '12345678901234567890.01',
        'date' => '2026-11-30T00:00:00+00:00',
        'errors' => [],
    ],
    'url' => '/probe',
    'version' => 'dev',
], 'Actual Inertia wire values differ from expected fixture.');
check(str_contains($json, '"errors":{}'), 'Empty errors must be object.');
check(str_contains($json, '"emptyList":[]'), 'Empty list changed.');
check(str_contains($json, '"map":{"a":true}'), 'Map mismatch.');
check(!str_contains($json, 'private-sentinel'), 'Private value leaked.');
check(!str_contains($json, '"optional"'), 'Omitted key materialized.');
check(str_contains((string) $optional->getContent(), '"optional":null'), 'Present nullable optional key lost.');
check(!str_contains($json, '"csrf"'), 'Unexpected CSRF field.');
check(str_contains((string) $withCsrf->getContent(), '"csrf":"fixture-token"'), 'CSRF field missing.');
check(str_contains((string) $withCsrf->getContent(), '"errors":{"title":"Required"}'), 'Error object mismatch.');

$cycle = [];
$cycle['self'] = &$cycle;
$rejected = [
    ['unsafe' => 9007199254740992],
    ['unsafe' => -9007199254740992],
    ['float' => INF],
    ['float' => NAN],
    ['object' => new stdClass()],
    ['state' => WireState::Open],
    ['nested' => new TaskData(1, 'x')],
    ['date' => new DateTimeImmutable()],
    ['bad' => "\xff"],
    ['errors' => []],
    ['csrf' => 'not-a-token'],
    ['mixed' => [0 => 'a', 'b' => 'c']],
    ['recursive' => $cycle],
];
foreach ($rejected as $index => $props) {
    try {
        PropsSerializer::export($props);
    } catch (InvalidArgumentException) {
        continue;
    }
    throw new RuntimeException('Unexpected accepted wire fixture: ' . $index);
}
try {
    new PageResult('Probe', (new ReflectionClass(WireProbe::class))->newInstanceWithoutConstructor());
    throw new RuntimeException('Uninitialized DTO exported.');
} catch (Error $error) {
    check(str_contains($error->getMessage(), 'must not be accessed before initialization'), 'Unexpected uninitialized DTO error.');
}
echo 'Wire probe: 13 positive checks, ' . (count($rejected) + 1) . ' rejected shapes.' . PHP_EOL;
