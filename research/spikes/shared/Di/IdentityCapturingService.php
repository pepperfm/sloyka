<?php

declare(strict_types=1);

namespace Framework\Spikes\Shared\Di;

// Намеренно ошибочная зависимость для отрицательного контроля.
final readonly class IdentityCapturingService
{
    public function __construct(public OperationIdentity $identity) {}
}
