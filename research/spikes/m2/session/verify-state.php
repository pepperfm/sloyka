<?php

declare(strict_types=1);

use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/SessionProbe.php';
require __DIR__ . '/RequestTokenStorage.php';
require __DIR__ . '/TaskInput.php';
require __DIR__ . '/ValidationRequest.php';
require __DIR__ . '/StackProbe.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$directory = getenv('M2_SESSION_PATH') ?: throw new RuntimeException('Run with a temporary storage directory');
session_id('original-session-state');
$_SESSION = ['sentinel' => 'original'];
$originalIni = ini_get_all('session', false);
$originalId = session_id();
$originalSession = $_SESSION;
$handler = static fn (): bool => false;
set_error_handler($handler);

$checkState = static function () use ($originalIni, $originalId, $originalSession, $handler): void {
    check(session_status() === PHP_SESSION_NONE, 'Session must be closed');
    check(session_id() === $originalId, 'Session id must be restored');
    check(ini_get_all('session', false) === $originalIni, 'Session ini must be restored');
    check($_SESSION === $originalSession, 'Session data must be restored');
    $previous = set_error_handler(static fn (): bool => false);
    restore_error_handler();
    check($previous === $handler, 'Error handler must be restored');
};

try {
    $request = Request::create('https://localhost/tasks');
    $response = SessionProbe::handle($request, static function (Request $current): Response {
        check($current->getSession()->isStarted(), 'Session is not active');
        $current->getSession()->set('counter', 1);
        return new Response('ok');
    });
    $checkState();
    $cookies = $response->headers->getCookies();
    check(count($cookies) === 1 && $cookies[0]->isSecure() && $cookies[0]->isHttpOnly() && $cookies[0]->getSameSite() === 'lax', 'HTTPS cookie policy');
    $cookie = $cookies[0]->getValue();

    $second = Request::create('http://localhost/tasks', cookies: ['M2SID' => $cookie]);
    $response = SessionProbe::handle($second, static function (Request $current): Response {
        check($current->getSession()->get('counter') === 1, 'State not saved');
        $current->getSession()->set('counter', 2);
        return new Response('', 500);
    });
    check($response->getStatusCode() === 500, 'Expected unsuccessful response');
    $checkState();

    try {
        SessionProbe::handle(Request::create('/tasks', cookies: ['M2SID' => $cookie]), static function (Request $current): never {
            $current->getSession()->set('counter', 3);
            throw new DomainException('fixture');
        });
        throw new RuntimeException('Expected exception');
    } catch (DomainException $error) {
        check($error->getMessage() === 'fixture', 'Unexpected exception');
    }
    $checkState();

    SessionProbe::handle(Request::create('/tasks', cookies: ['M2SID' => $cookie]), static function (Request $current): Response {
        check($current->getSession()->get('counter') === 1, 'Failed request persisted state');
        return new Response('ok');
    });
    $checkState();

    $withCookie = static fn (): Request => Request::create('/tasks', cookies: ['M2SID' => $cookie]);
    SessionProbe::handle($withCookie(), static function (Request $current): Response {
        $session = $current->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native session');
        }
        $session->getFlashBag()->set('errors', ['title' => 'required']);
        return new Response('', 303);
    });
    foreach ([200, 409, 500] as $status) {
        SessionProbe::handle($withCookie(), static function (Request $current) use ($status): Response {
            $session = $current->getSession();
            if (!$session instanceof Session) {
                throw new LogicException('Expected native session');
            }
            check($session->getFlashBag()->peek('errors') === ['title' => 'required'], 'Flash was consumed by replaced response');
            $current->attributes->set(SessionProbe::FLASH_RESPONSE, new Response('page'));
            return new Response('replacement', $status);
        });
        $checkState();
    }
    SessionProbe::handle($withCookie(), static function (Request $current): Response {
        $session = $current->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native session');
        }
        check($session->getFlashBag()->peek('errors') === ['title' => 'required'], 'Flash was lost after failed response');
        $page = new Response('page');
        $current->attributes->set(SessionProbe::FLASH_RESPONSE, $page);
        return $page;
    });
    SessionProbe::handle($withCookie(), static function (Request $current): Response {
        $session = $current->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native session');
        }
        check($session->getFlashBag()->peek('errors') === [], 'Successful target response did not consume flash');
        return new Response('ok');
    });
    $checkState();

    // Exercise the real HTTP boundary with mutable downstream transport metadata.
    $entrypoint = Application::configure(__DIR__)->with(
        new HttpModule(middleware: [static function (Request $current, Closure $next): Response {
            $session = $current->getSession();
            if (!$session instanceof Session) {
                throw new LogicException('Expected native session');
            }
            if ($current->getPathInfo() === '/seed') {
                $session->getFlashBag()->set('errors', ['title' => 'required']);
                return new Response('', 303);
            }
            if ($current->getPathInfo() === '/mutate') {
                $current->setMethod('GET');
                $current->headers->remove('Purpose');
                $current->headers->remove('Sec-Purpose');
                $current->server->set('HTTPS', 'off');
                $page = new Response('page');
                $current->attributes->set(SessionProbe::FLASH_RESPONSE, $page);
                return $page;
            }
            return $next($current);
        }]),
        new RoutingModule(routes: __DIR__ . '/routes.php'),
    )->build()->get(HttpEntrypoint::class);

    foreach ([
        ['HEAD', []],
        ['GET', ['HTTP_PURPOSE' => 'prefetch']],
        ['GET', ['HTTP_SEC_PURPOSE' => 'prefetch;prerender']],
    ] as [$method, $server]) {
        $seed = $entrypoint->handle(Request::create('https://localhost/seed', cookies: ['M2SID' => $cookie]), SessionProbe::handle(...));
        check($seed->getStatusCode() === 303, 'Flash seed failed');
        $checkState();
        $response = $entrypoint->handle(Request::create('https://localhost/mutate', $method, cookies: ['M2SID' => $cookie], server: $server), SessionProbe::handle(...));
        check($response->getStatusCode() === 200, 'Mutated request failed');
        if ($method === 'HEAD') {
            check($response->getContent() === '', 'Original HEAD must have no body');
        }
        $page = $entrypoint->handle(Request::create('https://localhost/tasks', cookies: ['M2SID' => $cookie]), SessionProbe::handle(...));
        $data = json_decode((string) $page->getContent(), true, flags: JSON_THROW_ON_ERROR);
        check(($data['errors']['title'] ?? null) === 'required', 'Original ' . $method . ' or prefetch lost flash after mutation');
        check($response->headers->getCookies()[0]->isSecure(), 'Original HTTPS lost Secure flag after mutation');
        $page = $entrypoint->handle(Request::create('https://localhost/tasks', cookies: ['M2SID' => $cookie]), SessionProbe::handle(...));
        $data = json_decode((string) $page->getContent(), true, flags: JSON_THROW_ON_ERROR);
        check(($data['errors'] ?? null) === [], 'Normal GET must consume flash');
        $checkState();
    }

    // A successful retry clears only the previous form errors, not other flash buckets.
    $csrf = '';
    SessionProbe::handle($withCookie(), static function (Request $current) use (&$csrf): Response {
        $session = $current->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native session');
        }
        $session->getFlashBag()->set('errors', ['title' => 'required']);
        $session->getFlashBag()->set('notice', ['keep me']);
        $manager = new \Symfony\Component\Security\Csrf\CsrfTokenManager(storage: new RequestTokenStorage($session));
        $csrf = $manager->getToken('tasks')->getValue();
        return new Response('ok');
    });
    $response = $entrypoint->handle(Request::create('http://localhost/tasks', 'POST', ['title' => 'Retry'], cookies: ['M2SID' => $cookie], server: ['HTTP_X_CSRF_TOKEN' => $csrf]), SessionProbe::handle(...));
    check($response->getStatusCode() === 303, 'Successful retry expected');
    SessionProbe::handle($withCookie(), static function (Request $current): Response {
        $session = $current->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native session');
        }
        check($session->getFlashBag()->peek('errors') === [], 'Successful retry retained stale errors');
        check($session->getFlashBag()->peek('notice') === ['keep me'], 'Successful retry cleared unrelated flash');
        return new Response('ok');
    });
    $checkState();

    putenv('M2_SESSION_PATH=' . $directory . '/missing');
    try {
        SessionProbe::handle(Request::create('/tasks'), static fn (): Response => new Response('unexpected'));
        throw new LogicException('Expected storage failure');
    } catch (ErrorException | RuntimeException $error) {
        $checkState();
    } finally {
        putenv('M2_SESSION_PATH=' . $directory);
    }
} finally {
    restore_error_handler();
}
echo "PASS: same-process session state, error handler, secure cookie, flash replacement, abort and storage failure\n";
