<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

final class SharedService
{
    public function describe(OperationIdentity $identity): string
    {
        return $identity->value;
    }
}
