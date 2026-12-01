<?php

declare(strict_types=1);

namespace Sloyka\Auth\Throttle;

use Sloyka\Http\Transport\RequestTransport;
use Symfony\Component\HttpFoundation\Request;

/*
 * Ограничение по адресу и паре адрес/логин до проверки пароля.
 */
final readonly class LoginThrottle
{
    public function __construct(private LoginThrottleConfig $config, private RequestTransport $transport)
    {
    }

    public function retryAfter(Request $request, string $normalizedLogin): ?int
    {
        $ip = $this->transport->original($request)->getClientIp();
        $packed = $ip === null ? false : inet_pton($ip);
        if ($packed === false) {
            throw new \LogicException('A validated client address is required.');
        }

        return new LoginThrottleStorage($this->config)->consume(
            $this->config,
            hash('sha256', $packed),
            hash('sha256', $normalizedLogin)
        );
    }
}
