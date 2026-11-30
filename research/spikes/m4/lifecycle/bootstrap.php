<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Framework\Tests\Fixtures\Database\ProbeSlot;

use function Framework\Tests\Fixtures\Database\probeBuilder;

$slot ??= new ProbeSlot(static fn (): Connection => ownedConnection());

return probeBuilder(__DIR__, $slot)->build();
