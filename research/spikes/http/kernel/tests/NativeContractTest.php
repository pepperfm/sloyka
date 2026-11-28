<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture\Tests;

use Framework\Spikes\Fixture\Dispatcher;
use Framework\Spikes\HttpTests\ContractTest;
use Framework\Spikes\Shared\Http\Effects;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__ . '/../../ContractTest.php';

final class NativeContractTest extends ContractTest
{
    private Dispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->dispatcher = new Dispatcher();
    }

    protected function handle(Request $request, Effects $effects, string $identity = 'A'): Response
    {
        return $this->dispatcher->handle($request, $effects, $identity);
    }
}
