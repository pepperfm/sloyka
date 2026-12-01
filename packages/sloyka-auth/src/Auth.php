<?php

declare(strict_types=1);

namespace Sloyka\Auth;

use Sloyka\Auth\Identity\IdentityContract;
use Sloyka\Auth\Identity\IdentityProviderContract;
use Sloyka\Http\Transport\RequestTransport;
use Sloyka\Session\Csrf\CsrfTokens;
use Sloyka\Session\Lifecycle\SessionBoundary;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/*
 * Явные операции с identity в пределах активного HTTP-запроса.
 */
final readonly class Auth
{
    public const string LOGIN = 'auth.login';

    public const string LOGOUT = 'auth.logout';

    private const string ID = '_sloyka.auth.id';

    /**
     * @var \WeakMap<Request, array{session: SessionInterface, id: string, identity: IdentityContract}>
     */
    private \WeakMap $identities;

    public function __construct(
        private IdentityProviderContract $provider,
        private SessionBoundary $boundary,
        private CsrfTokens $csrf,
        private RequestTransport $transport,
    ) {
        $this->identities = new \WeakMap();
    }

    /**
     * @phpstan-impure Identity зависит от текущего состояния сессии.
     */
    public function user(Request $request): ?IdentityContract
    {
        $session = $this->session($request);
        if (!$session->has(self::ID)) {
            unset($this->identities[$request]);

            return null;
        }
        $id = $session->get(self::ID);
        $cached = $this->identities[$request] ?? null;
        if ($cached !== null && $cached['session'] === $session && $cached['id'] === $id) {
            return $cached['identity'];
        }
        unset($this->identities[$request]);
        $identity = is_string($id) && self::validId($id) ? $this->resolve($id) : null;
        if ($identity === null) {
            $this->boundary->reset($request);

            return null;
        }
        $this->remember($request, $session, $identity);

        return $identity;
    }

    public function canLogin(Request $request): bool
    {
        return $this->canMutate($request, self::LOGIN);
    }

    public function login(Request $request, IdentityContract $identity): bool
    {
        if (!$this->canLogin($request)) {
            return false;
        }
        $id = $identity->authId();
        if (!self::validId($id) || ($resolved = $this->resolve($id)) === null) {
            return false;
        }
        unset($this->identities[$request]);
        $this->boundary->reset($request);
        $session = $this->session($request);
        $session->set(self::ID, $id);
        $this->remember($request, $session, $resolved);

        return true;
    }

    public function logout(Request $request): bool
    {
        if (!$this->canMutate($request, self::LOGOUT)) {
            return false;
        }
        unset($this->identities[$request]);
        $this->boundary->reset($request);

        return true;
    }

    private function remember(Request $request, SessionInterface $session, IdentityContract $identity): void
    {
        $this->identities[$request] = [
            'session' => $session,
            'id' => $identity->authId(),
            'identity' => $identity,
        ];
    }

    private function canMutate(Request $request, string $action): bool
    {
        $original = $this->transport->original($request);

        return $original->isMethod('POST')
            && $request->isMethod('POST')
            && $this->csrf->isValid($request, $action);
    }

    private function resolve(string $id): ?IdentityContract
    {
        $identity = $this->provider->findById($id);

        return $identity?->authId() === $id ? $identity : null;
    }

    private static function validId(string $id): bool
    {
        return $id !== ''
            && strlen($id) <= 255
            && $id === trim($id)
            && preg_match('//u', $id) === 1
            && preg_match('/[\x00-\x1f\x7f]/', $id) === 0;
    }

    private function session(Request $request): SessionInterface
    {
        $this->transport->original($request);
        if (!$request->hasSession(true) || !$request->getSession()->isStarted()) {
            throw new \LogicException('An active request session is required.');
        }

        return $request->getSession();
    }
}
