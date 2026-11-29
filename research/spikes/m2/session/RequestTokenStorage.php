<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Csrf\Exception\TokenNotFoundException;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

/** Spike: storage bridge only; generation and comparison belong to Symfony. */
final readonly class RequestTokenStorage implements TokenStorageInterface
{
    public function __construct(private SessionInterface $session)
    {
    }

    public function getToken(string $tokenId): string
    {
        if (!$this->hasToken($tokenId)) {
            throw new TokenNotFoundException();
        }

        return (string) $this->session->get('_csrf/' . $tokenId);
    }

    public function setToken(string $tokenId, #[SensitiveParameter] string $token): void
    {
        $this->session->set('_csrf/' . $tokenId, $token);
    }

    public function removeToken(string $tokenId): ?string
    {
        $value = $this->session->remove('_csrf/' . $tokenId);
        return is_string($value) ? $value : null;
    }

    public function hasToken(string $tokenId): bool
    {
        return $this->session->has('_csrf/' . $tokenId);
    }
}
