<?php

declare(strict_types=1);

namespace Framework\Tests\Fixtures\Http;

use Symfony\Component\HttpFoundation\Response;

final class DiagnosticBrokenController
{
    public function __construct()
    {
        throw new \RuntimeException('DI_PRIVATE_CANARY');
    }

    public function index(): Response
    {
        return new Response('unreachable');
    }
}
