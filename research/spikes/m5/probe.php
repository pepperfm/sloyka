<?php

declare(strict_types=1);

use DI\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

require __DIR__ . '/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

final readonly class PasswordProbe
{
    public function __construct(public NativePasswordHasher $hasher)
    {
    }
}

$profile = $argv[1] ?? '';
check(in_array($profile, ['minimal', 'security-http'], true), 'Unknown profile');
$container = new ContainerBuilder()->build();
$hasher = $container->get(PasswordProbe::class)->hasher;
$password = 'test-fixture-not-a-real-credential';
$hash = $hasher->hash($password);
check($hash !== $password, 'Plaintext password');
check($hasher->verify($hash, $password), 'Correct password rejected');
check(!$hasher->verify($hash, 'wrong-password'), 'Wrong password accepted');
check(!$hasher->needsRehash($hash), 'Fresh hash needs rehash');

$factory = new RateLimiterFactory(
    ['id' => 'auth-probe', 'policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 minute'],
    new InMemoryStorage(),
);
check($factory->create('alice')->consume()->isAccepted(), 'First attempt rejected');
check($factory->create('alice')->consume()->isAccepted(), 'Second attempt rejected');
check(!$factory->create('alice')->consume()->isAccepted(), 'Third attempt accepted');
check($factory->create('bob')->consume()->isAccepted(), 'Other identity throttled');

$directory = __DIR__ . '/sessions';
check(mkdir($directory, 0700), 'Session storage creation failed');
ini_set('session.save_handler', 'files');
ini_set('session.save_path', $directory);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
$start = static function (string $id = ''): Session {
    $storage = new NativeSessionStorage(['use_cookies' => 0, 'use_strict_mode' => 1, 'cache_limiter' => '']);
    $storage->setId($id);
    $session = new Session($storage);
    check($session->start(), 'Session start failed');

    return $session;
};

$session = $start();
$session->set('_csrf/login', 'old-csrf');
$oldId = $session->getId();
$request = Request::create('/login', 'POST');
$request->setSession($session);

if ($profile === 'security-http') {
    $user = new class implements \Symfony\Component\Security\Core\User\UserInterface {
        public function getRoles(): array
        {
            return ['ROLE_USER'];
        }

        public function getUserIdentifier(): string
        {
            return 'alice';
        }

        public function eraseCredentials(): void
        {
        }
    };
    $token = new \Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken($user, 'probe', ['ROLE_USER']);
    $strategy = new \Symfony\Component\Security\Http\Session\SessionAuthenticationStrategy(
        \Symfony\Component\Security\Http\Session\SessionAuthenticationStrategy::INVALIDATE,
    );
    $strategy->onAuthentication($request, $token);
} else {
    check($session->invalidate(), 'Login reset failed');
}
$newId = $session->getId();
check($newId !== $oldId, 'Session fixation');
check(!$session->has('_csrf/login'), 'Old CSRF survived login');
$session->set('_auth/id', 'alice');
$session->save();
check(!is_file($directory . '/sess_' . $oldId), 'Old session was not deleted');

$replayed = $start($oldId);
check($replayed->getId() !== $oldId, 'Strict mode accepted old ID');
check(!$replayed->has('_auth/id'), 'Old ID gained identity');
$replayed->save();

$authenticated = $start($newId);
check($authenticated->get('_auth/id') === 'alice', 'Identity did not persist');
check($authenticated->invalidate(), 'Logout reset failed');
check(!$authenticated->has('_auth/id'), 'Identity survived logout');
check($authenticated->getId() !== $newId, 'Logout did not rotate');
$authenticated->save();

echo "$profile: PHP-DI, password hasher, rate limiter, real native session login/replay/logout PASS\n";
