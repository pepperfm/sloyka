<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Sloyka\Auth\Auth;
use Sloyka\Auth\Login\LoginStatus;
use Sloyka\Auth\Login\PasswordLogin;
use Sloyka\Auth\Middleware\RequireIdentity;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Routing\Router;
use Sloyka\Session\Csrf\CsrfTokens;
use Sloyka\Tests\Fixtures\Auth\Provider;
use Sloyka\Tests\Fixtures\Auth\RaceGate;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $router->get('/login', static function (Request $request, Auth $auth, CsrfTokens $csrf): JsonResponse {
        $identity = $auth->user($request);
        $request->getSession()->set('guest-marker', 'guest');

        return new JsonResponse(['user' => $identity?->authId(), 'csrf' => $csrf->issue($request, Auth::LOGIN)]);
    })->name('login');

    $router->post('/login', static function (Request $request, PasswordLogin $login, Provider $provider): Response {
        $payload = $request->getPayload()->all();
        $name = $payload['login'] ?? null;
        $password = $payload['password'] ?? null;
        if (!is_string($name) || !is_string($password)) {
            return new JsonResponse(['message' => 'Invalid credentials'], 401);
        }
        $result = $login->attempt($request, strtolower(trim($name)), $password, $provider->credentials(...));

        return match ($result->status) {
            LoginStatus::Authenticated => new RedirectResponse('/private', 303),
            LoginStatus::InvalidCredentials => new JsonResponse(['message' => 'Invalid credentials'], 401),
            LoginStatus::Forbidden => new Response('Forbidden', 403),
            LoginStatus::Throttled => new JsonResponse(['message' => 'Too many attempts'], 429, ['Retry-After' => (string) $result->retryAfter]),
        };
    })->name('login.submit');

    $router->get('/private', static fn(Request $request, Auth $auth, CsrfTokens $csrf, Provider $provider): JsonResponse => new JsonResponse([
        'user' => $auth->user($request)?->authId(),
        'logout' => $csrf->issue($request, Auth::LOGOUT),
        'mutation' => $csrf->issue($request, 'task.complete'),
        'guestMarker' => $request->getSession()->has('guest-marker'),
        'lookups' => $provider->lookups(),
    ]))->name('private')->middleware(RequireIdentity::class);

    $router->post('/logout', static fn(Request $request, Auth $auth): Response => $auth->logout($request)
        ? new RedirectResponse('/login', 303)
        : new Response('Forbidden', 403))->name('logout');

    $router->get('/tasks/{id}', static function (Request $request, string $id, Auth $auth, Connection $db): Response {
        $owner = $auth->user($request)?->authId();
        $task = $db->fetchAssociative('SELECT id, owner_id, completed FROM m5_tasks WHERE id::text = ? AND owner_id = ?', [$id, $owner]);

        return $task === false ? new Response('Not Found', 404) : new JsonResponse($task);
    })->name('task.show')->middleware(RequireIdentity::class);

    $router->post('/tasks/{id}/complete', static function (Request $request, string $id, Auth $auth, CsrfTokens $csrf, Connection $db): Response {
        return $csrf->protect($request, static function (Request $current) use ($id, $auth, $db): Response {
            $owner = $auth->user($current)?->authId();
            if ($current->headers->get('X-Fixture-Race') === 'ownership') {
                $before = $db->fetchOne('SELECT owner_id FROM m5_tasks WHERE id::text = ?', [$id]);
                if ($before !== $owner) {
                    throw new \LogicException('Expected original owner before race.');
                }
                RaceGate::pause('ownership');
            }
            $count = $db->executeStatement('UPDATE m5_tasks SET completed = TRUE WHERE id::text = ? AND owner_id = ?', [$id, $owner]);

            return (int) $count === 1 ? new Response('', 204) : new Response('Not Found', 404);
        }, 'task.complete');
    })->name('task.complete')->middleware(RequireIdentity::class);

    $router->post('/fixture/race/logout', static function (Request $request, Auth $auth): Response {
        if ($auth->user($request) === null) {
            throw new \LogicException('Expected authenticated identity before logout.');
        }
        RaceGate::pause('logout');
        if (!$auth->logout($request) || $auth->user($request) !== null) {
            throw new \LogicException('Logout did not clear the cached identity.');
        }

        return new Response('', 204);
    })->name('fixture.race.logout')->middleware(RequireIdentity::class);

    $router->post('/fixture/race/login', static function (Request $request, Auth $auth, Provider $provider): Response {
        if ($auth->user($request) !== null) {
            throw new \LogicException('Expected guest before login.');
        }
        RaceGate::pause('login');
        $identity = $provider->findById('alice');
        if ($identity === null || !$auth->login($request, $identity) || $auth->user($request)?->authId() !== 'alice') {
            throw new \LogicException('Login did not replace the identity.');
        }

        return new Response('', 204);
    })->name('fixture.race.login');

    $router->post('/fixture/invalid', static function (Request $request): Response {
        $request->getSession()->set('_sloyka.auth.id', ['invalid']);

        return new Response('', 204);
    })->name('fixture.invalid');

    $router->post('/fixture/expire', static function (Request $request): Response {
        $request->getSession()->set('_framework.last_activity', time() - 3600);

        return new Response('', 204);
    })->name('fixture.expire');

    $router->post('/fixture/fail', static function (Request $request, Auth $auth, Provider $provider): never {
        $identity = $provider->findById('alice');
        if ($identity === null || !$auth->login($request, $identity)) {
            throw new \LogicException('Fixture login did not execute.');
        }

        throw new \RuntimeException('PRIVATE_FAILURE_CANARY');
    })->name('fixture.fail');

    $router->get('/fixture/transport', static function (Request $request, RequestTransport $transport): JsonResponse {
        $original = $transport->original($request);

        return new JsonResponse(['ip' => $original->getClientIp(), 'secure' => $original->isSecure(), 'host' => $original->getHost()]);
    })->name('fixture.transport');
};
