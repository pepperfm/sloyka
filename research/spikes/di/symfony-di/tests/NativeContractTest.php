<?php

declare(strict_types=1);

namespace Framework\Spikes\Fixture\Tests;

use Framework\Spikes\DiTests\ContractTest;
use Framework\Spikes\Fixture\NativeContainer;
use Psr\Container\ContainerInterface;

require_once __DIR__ . '/../../ContractTest.php';

final class NativeContractTest extends ContractTest
{
    protected function build(string $identity = 'A'): ContainerInterface
    {
        return NativeContainer::build($identity);
    }
}
