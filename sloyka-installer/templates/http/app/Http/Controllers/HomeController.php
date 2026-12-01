<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\JsonResponse;

final class HomeController
{
    public function index(): JsonResponse
    {
        return new JsonResponse(['app' => 'Sloyka']);
    }
}
