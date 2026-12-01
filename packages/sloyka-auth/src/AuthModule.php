<?php

declare(strict_types=1);

namespace Sloyka\Auth;

use Sloyka\Auth\Identity\IdentityProviderContract;
use Sloyka\Auth\Login\PasswordLogin;
use Sloyka\Auth\Middleware\RequireIdentity;
use Sloyka\Auth\Throttle\LoginThrottle;
use Sloyka\Auth\Throttle\LoginThrottleConfig;
use Sloyka\Core\Composition\ModuleContract;
use Sloyka\Core\Composition\Registration;
use Sloyka\Http\Transport\RequestTransport;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

use function DI\autowire;
use function DI\factory;
use function DI\get;
use function DI\value;

/*
 * Opt-in auth; регистрация не открывает session или DB.
 */
final readonly class AuthModule implements ModuleContract
{
    private const string DUMMY_HASH = '$2y$13$rPz/nq9436d7LbsWgAKPVO7TF6WWa7BM33x1pSGRcRe6uViZxrZWW';

    /**
     * @param class-string<IdentityProviderContract> $provider
     */
    public function __construct(
        private string $provider,
        private ?string $loginRoute = null,
        private ?PasswordHasherInterface $passwordHasher = null,
        private ?string $dummyHash = null,
        private ?LoginThrottleConfig $throttle = null,
    ) {
    }

    public function id(): string
    {
        return 'auth';
    }

    /**
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['session', 'routing'];
    }

    public function register(Registration $registration): void
    {
        if ($this->passwordHasher !== null && $this->dummyHash === null) {
            throw new \InvalidArgumentException('Custom password hasher requires a matching dummy hash.');
        }
        $registration->define(IdentityProviderContract::class, get($this->provider), false);
        $registration->define(AuthConfig::class, value(new AuthConfig($this->loginRoute, $this->dummyHash ?? self::DUMMY_HASH)), false);
        $registration->define(PasswordHasherInterface::class, value($this->passwordHasher ?? new NativePasswordHasher()), false);
        $registration->define(Auth::class, autowire(), false);
        $throttle = $this->throttle;
        $registration->define(LoginThrottle::class, factory(static fn(RequestTransport $transport): LoginThrottle => new LoginThrottle(
            $throttle ?? throw new \LogicException('Password login requires explicit durable throttling storage.'),
            $transport,
        )), false);
        $registration->define(PasswordLogin::class, autowire(), false);
        $registration->define(RequireIdentity::class, autowire(), false);
    }
}
