<?php

declare(strict_types=1);

namespace Example\Tasks;

use Sloyka\Frontend\InertiaRenderer;
use Sloyka\Frontend\PageFlash;
use Sloyka\Frontend\PageResult;
use Sloyka\Http\ResultResolverContract;
use Sloyka\Session\CsrfTokens;
use Sloyka\Session\FlashErrors;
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
        $flash = [];
        if ($result instanceof PageFlash && $result->page !== null) {
            $flash = $result->data;
            $result = $result->page;
        }
        if (!$result instanceof PageResult) {
            return $this->renderer->resolve($request, $result);
        }
        if ($result->component === 'Tasks/Show' && $request->attributes->get('_route') === 'tasks.show') {
            return $this->renderer->render($request, $result, [], $this->csrf->issue($request, TaskCsrf::ACTION), $flash);
        }
        if ($result->component !== 'Tasks/Index' || $request->attributes->get('_route') !== 'tasks.index') {
            return $this->renderer->render($request, $result, flash: $flash);
        }
        $errors = $this->errors->peek($request, 'tasks.index');
        $response = $this->renderer->render($request, $result, $errors, $this->csrf->issue($request, TaskCsrf::ACTION), $flash);
        $this->errors->delivered($request, $response, 'tasks.index', $errors);

        return $response;
    }
}
