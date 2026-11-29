<?php

declare(strict_types=1);

use Framework\Routing\Router;
use Framework\Routing\UrlGenerator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManager;

return static function (Router $router): void {
    $manager = static fn (Request $request): CsrfTokenManager => new CsrfTokenManager(storage: new RequestTokenStorage($request->getSession()));
    $csrf = static function (Request $request, Closure $next) use ($manager): Response {
        $value = $request->headers->get('X-CSRF-Token');
        if ($value === null || !$manager($request)->isTokenValid(new CsrfToken('tasks', $value))) {
            return new Response('Forbidden', 403);
        }
        return $next($request);
    };
    /**
     * @param array<string, mixed> $props
     * @param array<string, string> $errors
     */
    $render = static function (Request $request, string $component, array $props, array $errors = []): Response {
        $path = getenv('M2_VERSION_PATH') ?: throw new LogicException('Expected disposable version path');
        $version = file_get_contents($path);
        if ($version === false || $version === '') {
            throw new RuntimeException('Invalid fixture version');
        }
        return match (getenv('M2_ADAPTER')) {
            'thin' => ThinProtocol::render($request, $component, $props, $errors, $version),
            'candidate' => CandidateProtocol::render($request, $component, $props, $errors, $version),
            default => throw new LogicException('Unknown protocol fixture'),
        };
    };
    $router->get('/tasks', static function (Request $request, RequestStack $stack, UrlGenerator $urls) use ($manager, $render): Response {
        StackProbe::assertInside($request, $stack);
        $session = $request->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native session');
        }
        $response = $render($request, 'Index', [
            'title' => 'Task list',
            'showUrl' => $urls->generate('show'),
            'action' => $urls->generate('create'),
            'invalidUrl' => $urls->generate('invalid'),
            'csrf' => $manager($request)->getToken('tasks')->getValue(),
            'tasks' => $session->get('tasks', []),
        ], $session->getFlashBag()->peek('errors', []));
        $request->attributes->set(SessionProbe::FLASH_RESPONSE, $response);
        return $response;
    })->name('tasks')->middleware(StackProbe::class);
    $router->get('/show', static function (Request $request, UrlGenerator $urls) use ($render): Response {
        return $render($request, 'Show', ['title' => 'Task detail', 'backUrl' => $urls->generate('tasks')]);
    })->name('show');
    $router->post('/tasks', static function (Request $request, UrlGenerator $urls): Response {
        $session = $request->getSession();
        if (!$session instanceof Session) {
            throw new LogicException('Expected native session');
        }
        $input = TaskInput::validate($request->getPayload()->all()['title'] ?? null);
        if (is_array($input)) {
            if (ValidationRequest::wantsJson($request)) {
                return new JsonResponse(['errors' => $input], 422);
            }
            $session->getFlashBag()->set('errors', $input);
        } else {
            $session->getFlashBag()->get('errors');
            $tasks = $session->get('tasks', []);
            $tasks[] = $input->toArray();
            $session->set('tasks', $tasks);
        }
        return new RedirectResponse($urls->generate('tasks'), 303);
    })->name('create')->middleware(StackProbe::class, $csrf);
    $router->get('/invalid', static fn (): Response => new Response('Non-Inertia fixture'))->name('invalid');
};
