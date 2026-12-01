<?php

declare(strict_types=1);

namespace Sloyka\Auth\Login;

final readonly class LoginResult
{
    public function __construct(public LoginStatus $status, public ?int $retryAfter = null)
    {
        if (
            ($status === LoginStatus::Throttled) !== ($retryAfter !== null)
            || ($retryAfter !== null && $retryAfter < 1)
        ) {
            throw new \InvalidArgumentException('Invalid login result.');
        }
    }
}
