<?php

declare(strict_types=1);

use Sloyka\Core\Application;
use Sloyka\Http\HttpEntrypoint;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;
use Sloyka\Session\Lifecycle\SessionBoundary;
use Sloyka\Session\Lifecycle\SessionConfig;
use Sloyka\Session\SessionModule;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function checkState(bool $condition, string $message): void
{
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

$storage = $argv[1] ?? throw new \LogicException('Expected disposable session directory.');
$public = dirname(__DIR__, 3) . '/examples/tasks-current/public';
$app = Application::configure(__DIR__)->with(
    new HttpModule(middleware: [static function (Request $request, \Closure $next): Response {
        $response = $next($request);
        if ($request->headers->has('X-Test-Replace-Body')) {
            $response->setContent('{"replacement":true}');
        }

        return $response;
    }]),
    new RoutingModule(__DIR__ . '/routes.php'),
    new SessionModule(new SessionConfig($storage, $public)),
)->build();
$entry = $app->get(HttpEntrypoint::class);
$boundary = $app->get(SessionBoundary::class);
$stack = $app->get(RequestStack::class);
session_id('original-session-id-123456789');
$_SESSION = ['sentinel' => 'original'];
$_COOKIE['TASKSID'] = ['malformed-global'];
$ini = ini_get_all('session', false);
$handler = static fn(): bool => false;
set_error_handler($handler);

$assertRestored = static function () use ($stack, $ini, $handler): void {
    checkState(session_status() === PHP_SESSION_NONE, 'Native session still open.');
    checkState(session_id() === 'original-session-id-123456789', 'Native ID leaked.');
    checkState($_SESSION === ['sentinel' => 'original'], 'Global session leaked.');
    checkState($_COOKIE['TASKSID'] === ['malformed-global'], 'Cookie global leaked.');
    checkState(ini_get_all('session', false) === $ini, 'Native options leaked.');
    checkState($stack->getCurrentRequest() === null, 'Native stack leaked.');
    $previous = set_error_handler(static fn(): bool => false);
    restore_error_handler();
    checkState($previous === $handler, 'Error handler leaked.');
};

/**
 * @param array<string,string> $jar @param array<string,mixed> $headers
 */
$request = static function (array &$jar, string $path = '/state', string $method = 'GET', int $expected = 200, array $headers = [], string $body = '') use ($entry, $boundary, $assertRestored, $stack): Response {
    $q = Request::create('https://localhost' . $path, $method, cookies: $jar, content: $body);
    $q->headers->add($headers);
    $response = $entry->handle($q, static function (Request $current, \Closure $next) use ($boundary, $stack): Response {
        checkState($stack->getCurrentRequest() === null, 'Stack is not empty at boundary.');
        return $boundary->handle($current, static function (Request $current) use ($next, $stack): Response {
            checkState($current->hasSession(true) && $current->getSession()->isStarted(), 'Missing active request session.');
            checkState($stack->getCurrentRequest() === null, 'Stack populated before kernel.');
            return $next($current);
        });
    });
    checkState($response->getStatusCode() === $expected, $method . ' ' . $path . ': expected ' . $expected . ', got ' . $response->getStatusCode());
    $cookies = $response->headers->getCookies();
    if ($expected >= 500) {
        checkState($cookies === [] && $response->getContent() === 'Internal Server Error', 'Failure emitted cookie or private body.');
    } elseif ($cookies !== []) {
        $cookie = $cookies[0];
        $id = $cookie->getValue();
        if (!is_string($id)) {
            throw new \LogicException('Missing cookie ID.');
        }
        checkState($cookie->isSecure() && $cookie->isHttpOnly() && $cookie->getSameSite() === 'lax', 'Unsafe cookie.');
        $jar['TASKSID'] = $id;
    }
    checkState(!$q->hasSession(true), 'Closed session remains attached.');
    $assertRestored();

    return $response;
};

/**
 * @return array{count: int, csrf: string, errors: array<string, string>}
 */
function state(Response $response): array
{
    $data = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($data) || !is_int($data['count'] ?? null) || !is_string($data['csrf'] ?? null) || !is_array($data['errors'] ?? null)) {
        throw new \LogicException('Unexpected fixture state.');
    }
    $errors = [];
    foreach ($data['errors'] as $field => $message) {
        if (!is_string($field) || !is_string($message)) {
            throw new \LogicException('Unexpected fixture errors.');
        }
        $errors[$field] = $message;
    }

    return ['count' => $data['count'], 'csrf' => $data['csrf'], 'errors' => $errors];
}

try {
    $a = $b = [];
    $initial = state($request($a));
    $other = state($request($b));
    checkState($a !== $b && $initial['count'] === 0 && $other['count'] === 0, 'Initial isolation failed.');
    $token = ['X-CSRF-Token' => $initial['csrf']];
    $request($a, '/increment', 'POST', 403, ['X-CSRF-Token' => [$initial['csrf'], $initial['csrf']]]);
    $request($b, '/increment', 'POST', 403, $token);
    $request($a, '/increment', 'POST', 204, $token);
    checkState(state($request($a))['count'] === 1 && state($request($b))['count'] === 0, 'Mutation leaked.');
    $request($a, '/errors', 'POST', 204, $token);
    $replaced = $request($a, headers: ['X-Test-Replace-Body' => '1']);
    checkState($replaced->getContent() === '{"replacement":true}', 'Response body was not replaced.');
    checkState(state($request($a, headers: ['Purpose' => 'prefetch']))['errors'] === ['title' => 'required'], 'Flash lost after in-place response mutation.');

    $request($a, '/fail', 'GET', 500);
    $request($a, '/prepare-fail', 'GET', 500);
    checkState(state($request($a, headers: ['Purpose' => 'prefetch']))['errors'] === ['title' => 'required'], 'Flash lost on failure.');
    checkState(state($request($a))['count'] === 1, '500 mutation was committed.');
    checkState(state($request($a))['errors'] === [], 'Flash consumed twice.');
    /* Native files writes are not transactional: a failed serialization may reset its own data. */
    $c = [];
    $third = state($request($c));
    $thirdToken = ['X-CSRF-Token' => $third['csrf']];
    $request($c, '/increment', 'POST', 204, $thirdToken);
    $request($c, '/increment', 'POST', 204, $thirdToken);
    $request($c, '/save-fail', 'GET', 500);
    /* PHP detects the corrupt native file on the next read, fails closed, then resets it. */
    $request($c, expected: 500);
    $recovered = state($request($c));
    checkState($recovered['count'] === 0, 'Failed client did not reset its damaged state.');
    checkState(state($request($a))['count'] === 1 && state($request($b))['count'] === 0, 'Save failure affected other clients.');
    $old = $a['TASKSID'] ?? throw new \LogicException('Missing ID.');
    $request($a, '/expire', 'POST', 204, $token);
    $new = state($request($a));
    checkState($new['count'] === 0 && $a['TASKSID'] !== $old, 'Expiry did not rotate.');
    $request($a, '/increment', 'POST', 403, $token);
    $request($a, '/increment', 'POST', 204, ['X-CSRF-Token' => $new['csrf']]);
    $old = $a['TASKSID'];
    $request($a, '/rotate', 'POST', 204, ['X-CSRF-Token' => $new['csrf']]);
    checkState($a['TASKSID'] !== $old && state($request($a))['count'] === 0, 'Reset failed.');
    $request($a, '/increment', 'POST', 403, ['X-CSRF-Token' => $new['csrf']]);
    $forged = ['TASKSID' => str_repeat('a', 32)];
    checkState(state($request($forged))['count'] === 0 && $forged['TASKSID'] !== str_repeat('a', 32), 'Unknown ID accepted.');
    $malformed = ['TASKSID' => 'invalid'];
    $request($malformed);
    checkState($malformed['TASKSID'] !== 'invalid', 'Malformed ID accepted.');
    $api = $request($a, '/api/validate', 'POST', 422, ['Content-Type' => 'application/json'], '{}');
    checkState(str_contains((string) $api->getContent(), 'errors'), 'JSON 422 missing errors.');
    $assertRestored();
} finally {
    restore_error_handler();
}
echo "PASS native session state, save exception, expiry, rotation, CSRF, cleanup and JSON validation fixture\n";
