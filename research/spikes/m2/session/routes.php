<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;

return static function (Router $router): void {
    $manager = static fn (Request $request): CsrfTokenManager => new CsrfTokenManager(storage: new RequestTokenStorage($request->getSession()));
    $csrf = static function (Request $request, Closure $next) use ($manager): Response {
        $value = $request->headers->get('X-CSRF-Token');
        if ($value === null || !$manager($request)->isTokenValid(new CsrfToken('tasks', $value))) {
            return new Response('Forbidden', 403);
        }
        return $next($request);
    };
    $router->get('/tasks', static function (Request $request) use ($manager): JsonResponse {
        $session = $request->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native Symfony session');
        }
        $response = new JsonResponse([
            'token' => $manager($request)->getToken('tasks')->getValue(),
            'tasks' => $session->get('tasks', []),
            'errors' => (object) $session->getFlashBag()->peek('errors', []),
        ]);
        $request->attributes->set(SessionProbe::FLASH_RESPONSE, $response);
        return $response;
    })->name('tasks');
    $router->post('/tasks', static function (Request $request): Response {
        $raw = $request->getPayload()->all()['title'] ?? null;
        $validator = Validation::createValidator();
        $violations = $validator->validate($raw, new Assert\Sequentially([
            new Assert\NotNull(),
            new Assert\Type('string'),
            new Assert\Charset('UTF-8'),
            new Assert\NotBlank(normalizer: 'trim'),
            new Assert\Length(max: 80),
        ]));
        if (count($violations) > 0) {
            $violation = $violations[0] ?? throw new LogicException('Missing validation violation');
            $errors = ['title' => (string) $violation->getMessage()];
            if ($request->headers->get('Accept') === 'application/json') {
                return new JsonResponse(['errors' => $errors], 422);
            }
            $session = $request->getSession();
            if (!$session instanceof Session) {
                throw new LogicException('Expected native Symfony session');
            }
            $session->getFlashBag()->set('errors', $errors);
            return new RedirectResponse('/tasks', 303);
        }
        if (!is_string($raw)) {
            throw new LogicException('Invalid DTO input');
        }
        $title = trim($raw);
        $session = $request->getSession();
        $tasks = $session->get('tasks', []);
        $tasks[] = ['title' => $title];
        $session->set('tasks', $tasks);
        return new RedirectResponse('/tasks', 303);
    })->name('create')->middleware($csrf);
    // Negative test endpoints, only present inside this isolated spike.
    $router->get('/prepare-fail', static function (Request $request): Response {
        $response = new class () extends Response {
            public function prepare(Request $request): static
            {
                throw new RuntimeException('fixture preparation failed');
            }
        };
        $request->attributes->set(SessionProbe::FLASH_RESPONSE, $response);
        $request->getSession()->set('tasks', ['should not persist']);
        return $response;
    })->name('prepare-fail');
    $router->get('/sapi-fail', static function (Request $request): Response {
        echo 'fixture output must be discarded';
        $response = new Response('fixture body');
        $request->attributes->set(SessionProbe::FLASH_RESPONSE, $response);
        $request->getSession()->set('tasks', ['should not persist']);
        return $response;
    })->name('sapi-fail');
    $router->post('/expire', static function (Request $request): Response {
        $request->getSession()->set('last', time() - 61);
        return new Response('', 204);
    })->name('expire')->middleware($csrf);
    $router->post('/fail', static function (Request $request): Response {
        $request->getSession()->set('tasks', ['should not persist']);
        throw new RuntimeException('fixture exception');
    })->name('fail')->middleware($csrf);
};
