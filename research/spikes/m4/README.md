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
