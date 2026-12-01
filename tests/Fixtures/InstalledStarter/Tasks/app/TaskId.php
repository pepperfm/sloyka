<?php

declare(strict_types=1);

namespace App;

use Sloyka\Http\Errors\ErrorMapper;
use Sloyka\Http\Middleware\MiddlewareContract;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/*
 * Прикладной JS-safe диапазон до преобразования аргументов маршрута.
 */
final class TaskId implements MiddlewareContract
{
    public function handle(Request $request, \Closure $next): Response
    {
        $id = $request->attributes->get('id');
        if (
            !is_string($id)
            || strlen($id) > 16
            || preg_match('/^[1-9][0-9]*$/D', $id) !== 1
            || (strlen($id) === 16 && strcmp($id, '9007199254740991') > 0)
        ) {
            return ErrorMapper::response(404);
        }

        return $next($request);
    }
}
