<?php

declare(strict_types=1);

namespace Framework\Tests\Fixtures\Database;

use Closure;
use Doctrine\DBAL\Connection;
use Example\Tasks\TaskApplication;
use Framework\Core\ApplicationBuilder;
use Framework\Core\Registration;
use Framework\Session\SessionBoundary;
use Framework\Tests\Fixtures\Core\TestModule;
use LogicException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function DI\factory;

/** Только proof-of-concept: ресурс одного графа, не публичный API. */
final class ProbeSlot
{
    public ?Connection $connection = null;
    public int $resolutions = 0;
    public int $closed = 0;

    public function __construct(private readonly Closure $factory, private readonly bool $failCleanup = false)
    {
    }

    public function resolve(): Connection
    {
        ++$this->resolutions;

        return $this->connection = ($this->factory)();
    }

    public function close(): void
    {
        $connection = $this->connection;
        if ($connection === null) {
            return;
        }
        try {
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        } finally {
            $connection->close();
            $this->connection = null;
            ++$this->closed;
        }
        if ($this->failCleanup) {
            throw new LogicException('intentional cleanup failure sensitive-marker');
        }
    }

    public function around(SessionBoundary $session, Request $request, Closure $next): Response
    {
        return $session->handle($request, function (Request $current) use ($next): Response {
            try {
                return $next($current);
            } finally {
                $this->close();
            }
        });
    }

    /** Do not expose native DBAL parameters in framework diagnostics. */
    public function __debugInfo(): array
    {
        return ['resolutions' => $this->resolutions, 'closed' => $this->closed];
    }
}

final readonly class ProbeController
{
    public function __construct(private Connection $db)
    {
    }

    public function open(): Response
    {
        $this->db->beginTransaction();
        $this->db->executeStatement("INSERT INTO lifecycle_probe VALUES (1)");
        $this->db->beginTransaction();
        $this->db->executeStatement("INSERT INTO lifecycle_probe VALUES (2)");

        return new Response('open');
    }

    public function fail(): Response
    {
        $this->db->beginTransaction();
        $this->db->executeStatement("INSERT INTO lifecycle_probe VALUES (3)");
        throw new LogicException('intentional controller failure sensitive-marker');
    }

    public function ping(): Response
    {
        return new Response((string) $this->db->fetchOne('SELECT 1'));
    }
}

function probeBuilder(string $root, ProbeSlot $slot): ApplicationBuilder
{
    return TaskApplication::configure($root)->with(
        new TestModule('database-probe', [], static function (Registration $registration) use ($slot): void {
            $registration->define(Connection::class, factory(static fn (): Connection => $slot->resolve()));
        }),
    );
}
