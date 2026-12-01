<?php

declare(strict_types=1);

namespace Sloyka\Auth;

/*
 * Выделенная SQLite БД одного приложения. Одна транзакция на проверку обоих лимитов.
 */
final readonly class LoginThrottleStorage
{
    private \PDO $db;

    public function __construct(LoginThrottleConfig $config)
    {
        $path = $config->storagePath() . '/login-limiter.sqlite';
        $this->db = self::openDatabase($path);
    }

    /*
     * Отличает первоначальное создание от утраты или повреждения уже существовавшей БД.
     * Native flock защищает только открытие/инициализацию, а не обработку попытки входа.
     */
    private static function openDatabase(string $path): \PDO
    {
        $lockPath = "$path.init";
        self::validateFile($lockPath);
        $lock = fopen($lockPath, 'c+b');
        if ($lock === false) {
            throw new \RuntimeException('Cannot open login limiter initialization lock.');
        }

        try {
            $deadline = hrtime(true) + 5_000_000_000;
            while (!flock($lock, LOCK_EX | LOCK_NB)) {
                if (hrtime(true) >= $deadline) {
                    throw new \RuntimeException('Login limiter initialization lock timed out.');
                }
                usleep(10000);
            }
            if (!chmod($lockPath, 0600)) {
                throw new \RuntimeException('Cannot protect login limiter initialization lock.');
            }
            foreach ([$path, "$path-journal", "$path-wal", "$path-shm"] as $file) {
                self::validateFile($file);
            }
            clearstatcache(true, $path);
            $new = self::fileAbsent($path);
            $marker = stream_get_contents($lock);
            if (
                !is_string($marker)
                || !in_array($marker, ['', "initialized\n"], true)
                || ($new && $marker !== '')
            ) {
                throw new \RuntimeException('Login limiter database is missing or initialization state is invalid.');
            }
            if ($new) {
                self::markInitialized($lock);
            }
            $db = new \PDO("sqlite:$path", options: [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 5,
                \Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READWRITE | ($new ? \Pdo\Sqlite::OPEN_CREATE : 0),
            ]);
            if (!chmod($path, 0600)) {
                throw new \RuntimeException('Cannot protect login limiter database.');
            }
            $db->exec('PRAGMA trusted_schema = OFF');
            if ($new) {
                self::initialize($db);
            }
            self::requireSchema($db);
            if (!$new && $marker === '') {
                self::markInitialized($lock);
            }

            return $db;
        } finally {
            fclose($lock);
        }
    }

    /**
     * @param resource $lock
     */
    private static function markInitialized($lock): void
    {
        $marker = "initialized\n";
        if (fwrite($lock, $marker) !== strlen($marker) || !fflush($lock) || !fsync($lock)) {
            throw new \RuntimeException('Cannot persist login limiter initialization state.');
        }
    }

    public function consume(LoginThrottleConfig $config, string $address, string $login): ?int
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $now = time();
            $this->execute(
                'DELETE FROM attempts WHERE id IN (SELECT id FROM attempts WHERE expires_at <= ? ORDER BY expires_at LIMIT 128)',
                [$now],
            );
            $addressRetry = $this->retryAfter($now, $config->addressLimit, $address);
            if ($addressRetry !== null) {
                $this->db->exec('COMMIT');

                return $addressRetry;
            }

            $loginRetry = $this->retryAfter($now, $config->loginLimit, $address, $login);
            /* Даже отклонённая по login попытка расходует общий лимит адреса. */
            $this->execute(
                'INSERT INTO attempts (address, login, expires_at) VALUES (?, ?, ?)',
                [$address, $loginRetry === null ? $login : null, $now + $config->windowSeconds],
            );
            $this->db->exec('COMMIT');

            return $loginRetry;
        } catch (\Throwable $error) {
            $this->db->exec('ROLLBACK');

            throw $error;
        }
    }

    private static function requireSchema(\PDO $db): void
    {
        $statement = $db->query('PRAGMA user_version');
        if ($statement === false) {
            throw new \RuntimeException('Cannot read login limiter schema.');
        }
        $version = $statement->fetchColumn();
        $statement->closeCursor();
        if ($version !== 1) {
            throw new \RuntimeException('Unsupported login limiter schema.');
        }
    }

    private static function initialize(\PDO $db): void
    {
        $db->beginTransaction();
        try {
            $db->exec('CREATE TABLE attempts (id INTEGER PRIMARY KEY, address TEXT NOT NULL, login TEXT, expires_at INTEGER NOT NULL) STRICT');
            $db->exec('CREATE INDEX attempts_expiry ON attempts (expires_at)');
            $db->exec('CREATE INDEX attempts_address ON attempts (address, expires_at)');
            $db->exec('CREATE INDEX attempts_login ON attempts (address, login, expires_at)');
            $db->exec('PRAGMA user_version = 1');
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();

            throw $error;
        }
    }

    private function retryAfter(int $now, int $limit, string $address, ?string $login = null): ?int
    {
        $sql = 'SELECT COUNT(*) AS hits, MIN(expires_at) AS expires_at FROM attempts WHERE address = ? AND expires_at > ?';
        $parameters = [$address, $now];
        if ($login !== null) {
            $sql .= ' AND login = ?';
            $parameters[] = $login;
        }
        $statement = $this->execute($sql, $parameters);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        $statement->closeCursor();
        if (!is_array($row) || !is_int($row['hits'] ?? null)) {
            throw new \RuntimeException('Invalid login limiter state.');
        }
        if ($row['hits'] < $limit) {
            return null;
        }
        $expires = $row['expires_at'] ?? null;
        if (!is_int($expires) || $expires <= $now) {
            throw new \RuntimeException('Invalid login limiter expiry.');
        }

        return $expires - $now;
    }

    /**
     * @param list<int|string|null> $parameters
     */
    private function execute(string $sql, array $parameters): \PDOStatement
    {
        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new \RuntimeException('Login limiter storage operation failed.');
        }
        foreach ($parameters as $index => $value) {
            $type = match (true) {
                is_int($value) => \PDO::PARAM_INT,
                $value === null => \PDO::PARAM_NULL,
                default => \PDO::PARAM_STR,
            };
            $statement->bindValue($index + 1, $value, $type);
        }
        if (!$statement->execute()) {
            throw new \RuntimeException('Login limiter storage operation failed.');
        }

        return $statement;
    }

    private static function fileAbsent(string $file): bool
    {
        return !file_exists($file) && !is_link($file);
    }

    private static function validateFile(string $file): void
    {
        clearstatcache(true, $file);
        if (is_link($file)) {
            throw new \RuntimeException('Invalid login limiter database file.');
        }
        if (!file_exists($file)) {
            return;
        }
        $stat = @lstat($file);
        clearstatcache(true, $file);
        if ($stat === false && self::fileAbsent($file)) {
            return;
        }
        if (
            $stat === false
            || ($stat['mode'] & 0170000) !== 0100000
            || ($stat['mode'] & 0022) !== 0
            || $stat['uid'] !== posix_geteuid()
            || $stat['nlink'] !== 1
        ) {
            throw new \RuntimeException('Invalid login limiter database file.');
        }
    }
}
