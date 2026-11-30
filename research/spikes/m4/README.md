# M4 — research evidence

## Task 1 — Profile A / disposable PostgreSQL (30.11.2026)

Baseline: 5ae2ea43fa067db0c54055d19de2d52f7df28aed, master. Contract and fixture SQL: ../../profile-a/ (canonical M0 Evaluation protocol unchanged). No production source changed.

Inventory: PHP 8.6.0 CLI (PDO, pdo_pgsql, pgsql, mbstring); Homebrew PostgreSQL 17.12 postgres/initdb/pg_ctl/psql in /opt/homebrew/bin (also /opt/homebrew/opt/postgresql@17/bin); Bun 1.4.5; Node 24.22.1; Composer 2.11.1; cached Chromium 1254/1255 (browser launch not tested in this task). npm registry returns Nuxt 4.7.0, @nuxt/ui 4.13.1 (Inertia peer ^2.0.7 || ^3), @inertiajs/vue3 3.11.0. Common UI compatibility preliminary, no control apps installed. Actual dependency resolution and browser gate later.

`python3 research/spikes/m4/verify-cluster.py` exit 0: all three variants fixtures (20, 1..20, 6 completed), runtime INSERT/sequence/UPDATE/DELETE, forbidden DDL/role changes/marker update, cross-DB/admin DB rejection, wrong identity/marker rejection, clean normal and failure cleanup PASS. Poisoned inherited PGHOST/PGPORT/PGDATABASE/DATABASE_URL ignored. Server bound only to private Unix socket, SCRAM, separate owner/runtime roles (no elevated attributes), marker owned by admin. Foreground subprocess, bounded commands, SIGTERM cleanup; no existing cluster/service connection. No credentials in argv/evidence; provisioning secrets via stdin/password file and explicit child env. No runtime logging.

Chosen normalization: fixed Unicode White_Space set, scalar count; no NFC/NFKC. IDs JS-safe bigint, UTC timestamp. Evidence template records monotonic time and separates setup, feature, tests, pauses and framework-owned development. No historical timing reconstructed.

Reproduce from repository root with the command above. Cancellation handling is cooperative SIGTERM/KeyboardInterrupt; SIGKILL cannot guarantee cleanup. Browser and final control compatibility, DBAL/Migrations, actual lifecycle not yet verified.


## Task 1 / Task 2 initial fixture — review fixes (30.11.2026)

- Regression-first: timeout mock reproduced deletion of an owned directory while the process still reported running; repeat SIGTERM interrupted cleanup before the fix. `python3 -B research/spikes/m4/test-cluster.py`: 2/2 PASS after fix. No real process deliberately left running.
- Explicit mkdtemp lifecycle; no automatic removal after shutdown failure. Retain the owned directory and raise with its path when exit cannot be confirmed. SIGINT/SIGTERM protected during cleanup, cancellation deferred across process creation; postgres starts in a separate session. Startup error reports phase/exit code/socket state, not raw server diagnostics or secrets.
- `python3 -B research/spikes/m4/verify-cluster.py`: exit 0, all three variants PASS; SQL authorization failures require SQLSTATE 42501. Since psql applies VERBOSITY only after connection, rejected CONNECT must have both false database ACL and explicit server privilege denial (exit 2). Both roles and all foreign/admin databases checked. Real SIGTERM test confirms process exit and directory cleanup.
- `research/profile-a/validation-cases.json`: 23 title, 3 encoding and 14 id vectors. Independent Python sanity check PASS; application PHP/TS acceptance remains pending.
- DBAL fixture: license proprietary as in M3; `composer validate --strict --no-check-publish` and `composer check-platform-reqs` exit 0 on PHP 8.6.0. No update of locked dependencies. Task 2 SQL probe not yet implemented.
- Generated Python bytecode excluded from Git. No framework/runtime changes or logging. Hard SIGKILL and OS failure cannot guarantee cleanup; fail closed rather than removing data from an unconfirmed live process.

## Tasks 2–4 — DBAL, migrations, lifecycle (30.11.2026)

- DBAL 4.6.0 / deprecations 1.2.0 / psr/cache 3.0.0 / psr/log 3.0.2; Migrations 3.10.0 (15 дополнительных dev packages, exact lock). Registry latest stable на дату пробы. Docs: https://www.doctrine-project.org/projects/doctrine-dbal/en/4.6/reference/configuration.html ; https://www.doctrine-project.org/projects/doctrine-dbal/en/stable/reference/transactions.html ; https://www.doctrine-project.org/projects/doctrine-migrations/en/current/reference/custom-configuration.html .
- `python3 -B research/spikes/m4/dbal/verify.py`: clean isolated install from lock, validate/platform/audit and unchanged lock; actual PostgreSQL booleans, bigint int (including JS-unsafe), exact numeric string, NULL, UTC timestamp string, native typed binding including injection-like literal. Commit/rollback, nested savepoint, SQLSTATE 23505/23502/23514/25P02, recovery, explicit close/reconnect; missing config, wrong identity/password rejected; no credential output.
- `python3 -B research/spikes/m4/migrations/verify.py`: clean install/validate/platform/audit; native status, sync, up/down/up and idempotent migrate, failing DDL + data migration with SQLSTATE 23514 rolled back including metadata; runtime role CLI rejected; no-dev graph equals DBAL fixture. Task 7 must restrict default runtime DML on metadata.
- `python3 -B research/spikes/m4/lifecycle/verify.py`: actual ApplicationBuilder / DI / SessionBoundary / HttpEntrypoint, 20 checks in handle probe, cold no-config/no-manifest declaration and SAPI static/host/CSRF, real connection failure and rollback. Identical M3 generated sources. Two graphs use different DBs. Cleanup fault simulated after actual close, not induced native rollback failure. Lifecycle probe stays standalone under research instead of tests/Fixtures/Database until root DBAL dependency exists; no exclusions added to root PHPStan. Uses root dev vendor + disposable standalone DBAL vendor by design; independent DB consumer belongs to Task 6.
- All three above commands exit 0 on PHP 8.6.0 and 8.5.13 (second run via PATH=/opt/homebrew/opt/php@8.5/bin:$PATH). PostgreSQL 17.12, same owned disposable helper, no global changes. Secret/marker output guard in fixture runners. PHP lint 9 owned files PASS; root PHPUnit 225 tests / 788 assertions exit 0 (one existing upstream Spatie spl_object_hash deprecation on PHP 8.6). No M3 source/lock/generated changes. Full historical strict verify reserved for Task 8, not claimed here.
- ADR: docs/adr/0006-database.md. Graph deltas from actual lockfiles; planned final graphs not yet Composer-solved. Tasks 2–4 research gates passed; DatabaseModule not implemented yet.

## Tasks 2–4 — review fixes (30.11.2026)

- DBAL: dedicated connection-only probe with distinct exit 2 and exact safe rejection reason (configuration / identity / connection); good connection and all negative cases precede the mutating SQL probe. Original and test credentials/markers checked; full transactional probe requires the actual intended exception. Native DBAL API unchanged.
- Migrations: expected failure requires actual DBAL SQLSTATE 23514, followed by existing DDL/data/metadata assertions; runtime CLI denial requires the owner-role reason. No raw exception messages in evidence.
- `python3 -B research/spikes/m4/test-negative-gates.py`: mutation regression. In disposable copies only, disabling identity guard or throwing before migration used to produce exit 0; after fix both mutations fail for the intended reason. Repository source not mutated by test.
- SAPI: `owned_server.py` owns the foreground PHP child, defers SIGTERM/SIGINT across spawn/cleanup, terminates then escalates to kill on timeout, restores previous handlers and reports unconfirmed shutdown; lifecycle temp directory retained in that case. No inherited PHP_CLI_SERVER_WORKERS. `python3 -B research/spikes/m4/lifecycle/test-owned-server.py`: 4 tests (live PHP HTTP request followed by SIGTERM and confirmed exit; mocked spawn cancellation, repeated cancellation during cleanup, shutdown timeout). Hard SIGKILL of runner or OS failure still outside guarantees.
- Lifecycle runner installs DBAL from its lock into its own disposable directory (requires existing root Composer dev install, no preinstalled research DBAL vendor). Unused import removed.
- Full DBAL, migrations, lifecycle, mutation and SAPI regression suites rerun with PHP 8.6.0 and 8.5.13: all exit 0. No application code, M3 lockfiles or dependency versions changed; no logging. Historical strict gate and native rollback failure tests remain planned.

### Повторное review-fix: вложенный mutation-runner (30.11.2026)

- `gate_runner.py`: собственный foreground Python child в отдельной session; флаговая обработка SIGTERM/SIGINT перед spawn и при ожидании, deadline 120s, мягкий terminate и grace 60s (дольше текущих 20s + 10s shutdown PostgreSQL). Не посылает SIGKILL вложенному runner. При неподтверждённом завершении дочернего процесса или явной ошибке остановки PostgreSQL сохраняется mutation directory и возвращается ошибка. Hard kill/OS failure остаются вне гарантии.
- `test-gate-runner.py`: 6/6 PASS, в том числе реальный таймаут с выполненным finally дочернего Python, cancellation при spawn, повторные сигналы при cleanup, unconfirmed stop без kill, сообщение об ошибке остановки PostgreSQL и обычный exit/output.
- `test-negative-gates.py`: 2/2 PASS на временных копиях, точный exit 1 и финальная строка RuntimeError; больше не принимает ошибку cleanup, содержащую исходное исключение в цепочке, за успешный mutation test. Использует sys.executable и явные проверки вместо assert, отключаемого Python -O.
- Повторные `test-cluster.py` (2/2), `lifecycle/test-owned-server.py` (4/4) и git diff --check: exit 0. Framework/DBAL/migration implementation unchanged; logging none.
