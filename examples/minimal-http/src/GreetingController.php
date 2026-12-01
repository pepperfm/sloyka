<?php

declare(strict_types=1);

namespace Example;

use Sloyka\Routing\Url\UrlGenerator;
use Symfony\Component\HttpFoundation\JsonResponse;

/*
 * Пример constructor DI и генерации именованной ссылки.
 */
final readonly class GreetingController
{
    public function __construct(private UrlGenerator $urls)
    {
    }

    public function show(string $name): JsonResponse
    {
        return json([
            'message' => "Hello, $name",
            'url' => $this->urls->generate('hello', ['name' => $name]),
        ]);
    }
}
