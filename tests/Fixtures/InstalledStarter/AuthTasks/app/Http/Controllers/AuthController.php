<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTO\LoginProps;
use App\IdentityProvider;
use Sloyka\Auth\Auth;
use Sloyka\Auth\Login\LoginStatus;
use Sloyka\Auth\Login\PasswordLogin;
use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageNavigation;
use Sloyka\Frontend\Pages\PageRedirect;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Session\Csrf\CsrfTokens;
use Sloyka\Session\Flash\FlashErrors;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class AuthController
{
    public function __construct(
        private FlashErrors $errors,
        private PageRedirect $redirect,
        private RequestTransport $transport,
    ) {
    }

    public function loginPage(Request $request, CsrfTokens $csrf): PageResult
    {
        return Page::render('Login', new LoginProps($csrf->issue($request, Auth::LOGIN)));
    }

    public function login(Request $request, PasswordLogin $login, IdentityProvider $provider, Auth $auth): PageNavigation|Response
    {
        if (!$auth->canLogin($request)) {
            return new Response('Forbidden', 403);
        }
        $input = $request->getPayload()->all();
        $name = $input['login'] ?? null;
        $password = $input['password'] ?? null;
        if (!is_string($name) || !is_string($password)) {
            return $this->failure($request, 'Invalid credentials', 401);
        }
        $result = $login->attempt($request, strtolower(trim($name)), $password, $provider->credentials(...));

        return match ($result->status) {
            LoginStatus::Authenticated => toRoute('tasks.index')->flash('message', 'Signed in'),
            LoginStatus::InvalidCredentials => $this->failure($request, 'Invalid credentials', 401),
            LoginStatus::Forbidden => new Response('Forbidden', 403),
            LoginStatus::Throttled => $this->failure($request, 'Too many attempts', 429, $result->retryAfter),
        };
    }

    public function logout(Request $request, Auth $auth): PageNavigation|Response
    {
        return $auth->logout($request)
            ? toRoute('login')->flash('message', 'Signed out')
            : new Response('Forbidden', 403);
    }

    private function failure(Request $request, string $message, int $status, ?int $retryAfter = null): Response
    {
        $original = $this->transport->original($request);
        $headers = $retryAfter === null ? [] : ['Retry-After' => (string) $retryAfter];
        if ($original->getPreferredFormat('html') === 'json') {
            return new JsonResponse(['message' => $message], $status, $headers);
        }
        $this->errors->put($request, 'login', ['login' => $message]);
        $response = $this->redirect->toRoute('login');
        $response->headers->add($headers);

        return $response;
    }
}
