<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;
use Symfony\Component\HttpFoundation\Session\Storage\Proxy\AbstractProxy;

final class SessionProbe
{
    public const string FLASH_RESPONSE = '_m2_flash_response';

    public static function handle(Request $request, Closure $next): Response
    {
        if (self::status() !== PHP_SESSION_NONE || ini_get('session.save_handler') !== 'files') {
            throw new LogicException('Expected inactive native files storage');
        }
        // Transport policy is based on the original request, not downstream mutations.
        $isGet = $request->isMethod('GET');
        $purpose = implode(',', [
            ...$request->headers->all('Purpose'),
            ...$request->headers->all('Sec-Purpose'),
        ]);
        $isPrefetch = str_contains(strtolower($purpose), 'prefetch');
        $secure = $request->isSecure();
        $options = [
            'name' => 'M2SID', 'save_path' => getenv('M2_SESSION_PATH') ?: throw new LogicException(),
            'use_cookies' => '0', 'use_only_cookies' => '1', 'use_trans_sid' => '0',
            'cache_limiter' => '', 'use_strict_mode' => '1',
            // Deterministic isolated fixture only; production GC policy is not decided here.
            'gc_probability' => '0',
            'cache_expire' => '0', 'lazy_write' => '1',
        ];
        $previous = [];
        $oldId = session_id();
        if ($oldId === false) {
            throw new RuntimeException('Cannot read native session ID');
        }
        $oldSession = $_SESSION ?? null;
        set_error_handler(static function (int $severity, string $message): never {
            throw new ErrorException($message, 0, $severity);
        });
        try {
            foreach ($options as $key => $value) {
                $previous[$key] = ini_get('session.' . $key);
                if (ini_set('session.' . $key, $value) === false) {
                    throw new RuntimeException('Session configuration failed');
                }
            }
            // Native files retains ID validation and locking; no replacement handler.
            $storage = new NativeSessionStorage(['use_cookies' => '0'], new class extends AbstractProxy {});
            $candidate = $request->cookies->all()['M2SID'] ?? '';
            $storage->setId(is_string($candidate) && preg_match('/^[a-zA-Z0-9,-]{22,250}$/D', $candidate) ? $candidate : '');
            $session = new Session($storage);
            $session->start();
            $request->setSession($session);
            $last = $session->get('last');
            if (is_int($last) && $last < time() - 60) {
                if (!$session->invalidate()) {
                    throw new RuntimeException('Session reset failed');
                }
            }
            $session->set('last', time());
            $request->attributes->remove(self::FLASH_RESPONSE);
            $response = $next($request);
            if ($response->getStatusCode() >= 500) {
                return $response;
            }
            // next() is the prepared-response boundary, including the SAPI guard when served.
            // Consume only the successful page response that actually carried the errors.
            if ($isGet
                && !$isPrefetch
                && $response->getStatusCode() === 200
                && $request->attributes->get(self::FLASH_RESPONSE) === $response
            ) {
                $session->getFlashBag()->get('errors');
            }
            $id = $session->getId();
            $response->headers->setCookie(Cookie::create('M2SID', $id, path: '/', secure: $secure, httpOnly: true, sameSite: Cookie::SAMESITE_LAX));
            $response->headers->set('Cache-Control', 'private, no-store');
            $session->save();
            if (self::status() !== PHP_SESSION_NONE) {
                throw new RuntimeException('Session did not close');
            }
            return $response;
        } finally {
            $request->attributes->remove(self::FLASH_RESPONSE);
            try {
                if (self::status() === PHP_SESSION_ACTIVE) {
                    if (!session_abort()) {
                        throw new RuntimeException('Session abort failed');
                    }
                }
                if (session_id($oldId) === false) {
                    throw new RuntimeException('Session ID restore failed');
                }
                foreach (array_reverse($previous, true) as $key => $value) {
                    if (ini_set('session.' . $key, (string) $value) === false) {
                        throw new RuntimeException('Session option restore failed');
                    }
                }
                if ($oldSession === null) {
                    unset($_SESSION);
                } else {
                    $_SESSION = $oldSession;
                }
            } finally {
                restore_error_handler();
            }
        }
    }
    /**
     * Native session status can change across storage and middleware calls.
     *
     * @phpstan-impure
     */
    private static function status(): int
    {
        return session_status();
    }
}
