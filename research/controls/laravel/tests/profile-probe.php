<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

final class ProbeFailure extends LogicException {}

function check(bool $valid, string $reason): void
{
    if (!$valid) {
        throw new ProbeFailure($reason);
    }
}

try {
    $host = getenv('DB_HOST');
    $role = getenv('DB_USERNAME');
    $marker = getenv('PROFILE_DB_MARKER');
    check(is_string($host) && preg_match('~^/(?:private/)?tmp/m4-pg-[a-zA-Z0-9_-]+/sock$~D', $host) === 1 && is_dir($host)
        && getenv('DB_DATABASE') === 'laravel' && in_array($role, ['laravel_runtime', 'laravel_owner'], true)
        && is_string($marker) && preg_match('/^[a-f0-9]{32}$/D', $marker) === 1, 'Invalid owned target');
    $identity = DB::selectOne('SELECT current_database() AS db, current_user AS role, marker FROM runner_guard.identity');
    check($identity->db === 'laravel' && $identity->role === $role && $identity->marker === $marker, 'Wrong owned target');
    if (($argv[1] ?? '') === 'rollback') {
        check($role === 'laravel_runtime' && DB::table('tasks')->count() === 20, 'Expected runtime seed');
        try {
            DB::transaction(static function (): void {
                DB::table('tasks')->insert(['title' => 'rollback A']);
                DB::table('tasks')->insert(['title' => 'rollback B']);
                check(DB::table('tasks')->count() === 22, 'Missing writes before rollback');
                throw new DomainException('Intentional failure');
            });
            throw new LogicException('Rollback exception swallowed');
        } catch (DomainException $error) {
            check($error->getMessage() === 'Intentional failure', 'Unrelated failure');
        }
        check(DB::table('tasks')->count() === 20, 'Rollback leaked writes');
        try {
            DB::transaction(static fn () => DB::table('tasks')->insert(['title' => '']));
            throw new LogicException('Constraint absent');
        } catch (Illuminate\Database\QueryException $error) {
            check($error->getCode() === '23514', 'Wrong constraint failure');
        }
        check(DB::table('tasks')->count() === 20, 'Transaction did not recover');
    }
    echo "Owned Laravel identity/operation PASS\n";
} catch (ProbeFailure $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Laravel probe failed: ' . get_class($error) . ' line ' . $error->getLine() . PHP_EOL);
    exit(1);
} finally {
    DB::disconnect();
}
