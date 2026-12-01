<?php

declare(strict_types=1);

namespace App;

use Framework\Frontend\InertiaRenderer;
use Framework\Frontend\PageResult;
use Framework\Http\ResultResolver;
use Framework\Session\CsrfTokens;
use Framework\Session\FlashErrors;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/* Общая CSRF scope для форм создания и завершения. */
final readonly class TaskPageRenderer implements ResultResolver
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
