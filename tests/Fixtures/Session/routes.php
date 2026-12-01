<?php

declare(strict_types=1);

use Example\Tasks\CreateTaskInput;
use Example\Tasks\TaskCsrf;
use Sloyka\Routing\Router;
use Sloyka\Session\Csrf\CsrfTokens;
use Sloyka\Session\Flash\FlashErrors;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

return static function (Router $router): void {
    $router->get('/state', static function (Request $request, CsrfTokens $csrf, RequestStack $stack, FlashErrors $errors): JsonResponse {
        if ($stack->getCurrentRequest() !== $request || $stack->getSession() !== $request->getSession()) {
            throw new \LogicException('Native stack mismatch.');
        }
        $session = $request->getSession();
        $messages = $errors->peek($request, 'state');
        $response = new JsonResponse([
            'count' => $session->get('count', 0),
            'csrf' => $csrf->issue($request, TaskCsrf::ACTION),
            'errors' => (object) $messages,
        ]);
        $errors->delivered($request, $response, 'state', $messages);

        return $response;
    })->name('state');
    $router->post('/increment', static function (Request $request): Response {
        $session = $request->getSession();
        $session->set('count', (int) $session->get('count', 0) + 1);

        return new Response('', 204);
    })->name('increment')->middleware(TaskCsrf::class);
    $router->post('/expire', static function (Request $request): Response {
        $request->getSession()->set('_framework.last_activity', time() - 3600);

        return new Response('', 204);
    })->name('expire')->middleware(TaskCsrf::class);
    $router->post('/rotate', static function (Request $request): Response {
        if (!$request->getSession()->invalidate()) {
            throw new \RuntimeException('Cannot invalidate.');
        }

        return new Response('', 204);
    })->name('rotate')->middleware(TaskCsrf::class);
    $router->post('/errors', static function (Request $request, FlashErrors $errors): Response {
        $errors->put($request, 'state', ['title' => 'required']);

        return new Response('', 204);
    })->name('errors')->middleware(TaskCsrf::class);
    $router->get('/fail', static function (Request $request): Response {
        $request->getSession()->set('count', 999);
        throw new \RuntimeException('Fixture failure.');
    })->name('fail');
    $router->get('/prepare-fail', static function (Request $request): Response {
        $request->getSession()->set('count', 999);

        return new class extends Response {
            public function prepare(Request $request): static
            {
                throw new \RuntimeException('Prepare failed.');
            }
        };
    })->name('prepare-fail');
    $router->get('/save-fail', static function (Request $request): Response {
        $request->getSession()->set('invalid', new class {
            /**
             * @return array<never, never>
             */
            public function __serialize(): array
            {
                throw new \RuntimeException('Save failed.');
            }
        });

        return new Response('must not succeed');
    })->name('save-fail');
    $router->post('/api/validate', static function (Request $request): JsonResponse {
        $result = CreateTaskInput::validate($request->getPayload()->all()['title'] ?? null);

        return is_array($result) ? new JsonResponse(['errors' => $result], 422) : new JsonResponse(['title' => $result->title]);
    })->name('api.validate');
};
