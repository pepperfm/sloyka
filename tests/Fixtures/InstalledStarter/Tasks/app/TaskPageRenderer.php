<?php

declare(strict_types=1);

namespace App;

use Sloyka\Frontend\Inertia\InertiaRenderer;
use Sloyka\Frontend\Pages\PageResult;
use Sloyka\Http\Response\ResultResolverContract;
use Sloyka\Session\Csrf\CsrfTokens;
use Sloyka\Session\Flash\FlashErrors;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Общая CSRF scope для форм создания и завершения.
 */
final readonly class TaskPageRenderer implements ResultResolverContract
{
    public function __construct(
        private InertiaRenderer $renderer,
        private CsrfTokens $csrf,
        private FlashErrors $errors,
    ) {
    }

    public function resolve(Request $request, mixed $result): ?Response
    {
        if (!$result instanceof PageResult) {
            return null;
        }
        if ($result->component === 'Tasks/Show' && $request->attributes->get('_route') === 'tasks.show') {
            return $this->renderer->render($request, $result, [], $this->csrf->issue($request, TaskCsrf::ACTION));
        }
        if (
            $result->component !== 'Tasks/Index'
            || $request->attributes->get('_route') !== 'tasks.index'
        ) {
            return $this->renderer->render($request, $result);
        }
        $errors = $this->errors->peek($request, 'tasks.index');
        $response = $this->renderer->render($request, $result, $errors, $this->csrf->issue($request, TaskCsrf::ACTION));
        $this->errors->delivered($request, $response, 'tasks.index', $errors);

        return $response;
    }
}
