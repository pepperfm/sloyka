<?php

declare(strict_types=1);

namespace Sloyka\Auth\Login;

use Sloyka\Auth\Auth;
use Sloyka\Auth\AuthConfig;
use Sloyka\Auth\Identity\PasswordIdentityContract;
use Sloyka\Auth\Throttle\LoginThrottle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/*
 * Проверка credentials с dummy hash для отсутствующей identity.
 */
final readonly class PasswordLogin
{
    public function __construct(
        private Auth $auth,
        private PasswordHasherInterface $hasher,
        private AuthConfig $config,
        private LoginThrottle $throttle,
    ) {
        if ($this->hasher->needsRehash($this->config->dummyHash)) {
            throw new \InvalidArgumentException('Dummy hash must match the configured password hasher.');
        }
    }

    /**
     * @param \Closure(string): ?PasswordIdentityContract $resolve
     */
    public function attempt(
        Request $request,
        string $normalizedLogin,
        #[\SensitiveParameter]
        string $password,
        \Closure $resolve,
    ): LoginResult {
        if (!$this->auth->canLogin($request)) {
            return new LoginResult(LoginStatus::Forbidden);
        }

        $validLogin = $normalizedLogin !== ''
            && strlen($normalizedLogin) <= 320
            && $normalizedLogin === trim($normalizedLogin)
            && preg_match('//u', $normalizedLogin) === 1
            && preg_match('/[\x00-\x1f\x7f]/', $normalizedLogin) === 0;
        $retryAfter = $this->throttle->retryAfter($request, $validLogin ? $normalizedLogin : '');
        if ($retryAfter !== null) {
            return new LoginResult(LoginStatus::Throttled, $retryAfter);
        }

        $identity = $validLogin ? $resolve($normalizedLogin) : null;
        $valid = $this->hasher->verify($identity?->passwordHash() ?? $this->config->dummyHash, $password);
        if (!$valid || $identity === null || !$this->auth->login($request, $identity)) {
            return new LoginResult(LoginStatus::InvalidCredentials);
        }

        return new LoginResult(LoginStatus::Authenticated);
    }
}
