<?php

declare(strict_types=1);

namespace App\Http;

use Sloyka\Frontend\Inertia\InertiaRenderer;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Http\Response\ResultResolverContract;
use Sloyka\Session\Flash\FlashErrors;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Передаёт одноразовые ошибки формы входа в Inertia protocol props.
 */
final readonly class AuthPageRenderer implements ResultResolverContract
{
    public function __construct(private InertiaRenderer $renderer, private FlashErrors $errors)
    {
    }

    public function resolve(Request $request, mixed $result): ?Response
    {
        if (
            !$result instanceof PageResult
            || $result->component !== 'Login'
            || $request->attributes->get('_route') !== 'login'
        ) {
            return $this->renderer->resolve($request, $result);
        }
        $errors = $this->errors->peek($request, 'login');
        $response = $this->renderer->render($request, $result, $errors);
        $this->errors->delivered($request, $response, 'login', $errors);

        return $response;
    }
}
