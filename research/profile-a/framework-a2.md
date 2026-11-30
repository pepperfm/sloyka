# Framework Profile A — A2 implementation record

Start: 2026-11-30T13:42:36Z, clean 4902f821dfb2980755b457c200771d88e03f3496 (Tasks 5–8 accepted).
Operator: ChatGPT agent + Local Workspace, user initiates checkpoint; human review separate.
A1: historical M3 starter 5ae2ea43fa067db0c54055d19de2d52f7df28aed, reproducible archived strict M3; prospective A1 setup/feature timing not measured. DB module and research costs excluded from A2 app adaptation.
A2: prospective start before app code writes. Start lock hashes recorded below. Wall-clock start and pre-write monotonic sample recorded, no operator pause split captured; not claim comparable timing without a measured replay.
Scope frozen by research/profile-a/spec.md; no app-specific widening of framework routing or type generator.

Monotonic sample before writes: 726214.915671916
- composer.lock: 9275c21a4c976e566b0e7194ed600e129d15de54796247b785d55faf77dd0da2
- examples/tasks/composer.lock: aeb36ccce3c6877067d23b3f185edaff128d1e96f2df3403860b217024612df7
- examples/tasks/bun.lock: 90ab323b1e63c21e02989fa6a2e71416947985d87fd5197ee5903b223b08e1eb

## A2 implementation / verification evidence

- Runtime: PHP 8.6.0 (PHP 8.5.13 compatibility checks/style), Composer 2.11.1, Bun 1.4.5, PostgreSQL 17.12 Homebrew, Python 3.15.2, Nuxt UI 4.13.1 (unchanged lock). Same machine as frozen profile.
- Runtime graph Core/HTTP/Frontend/DB/Tasks: 5/21/22/10/33; root dev 104, Tasks dev 26. Four packages moved from dev to runtime; all versions identical. No framework package source changes. Root composer.lock and Tasks bun.lock unchanged. Generated TS regenerated from declarations, not edited.
- TaskStore: native DBAL, explicit parameter types, exact positive JS-safe id / bool / UTC timestamp mapping. App middleware rejects overflow before generic int resolver. Common CSRF mutation scope, session-specific errors; shared DB. Scope follows profile A; no auth, delete, general edit, ORM, new framework API.
- Test setup: each browser case, SAPI/prebuilt and PHP oracle has its own disposable DB; seeded profile uses schema prepared by dev migration CLI, resets/fixtures only owned by test role, then no-dev mirrored runtime without root vendor. No real credentials or DB data in evidence.
- Commands executed: `composer test` (PHP 8.6: 256/837, existing Spatie deprecation); `composer analyse`, PHP CS Fixer (8.5), `php examples/tasks/bin/types-generate --check` (8.5); `bun run build` and `bun run typecheck` in Tasks; `python3 -B tooling/test-verify-m1.py`, `test-verify-m2.py`, `test-verify-m4.py` (27 tests), `verify-m4-graphs.py`. Independent clean types (execution c6714be5-f108-45be-81c9-e3702cc8b06f) and M2 browser-only (4e1cefca-3e65-4965-89a6-250b0d7f0200) both exit 0. Real SQL/SAPI (526b907f-1b1a-41d2-90a4-90e12e717b91) exit 0; exact final row counts 2/23.
- Strict run started 13:59:24 UTC; command `PHP_CS_FIXER_PHP_DIR=/opt/homebrew/opt/php@8.5/bin PLAYWRIGHT_BROWSERS_PATH="$PWD/examples/tasks/.cache/playwright" python3 -B tooling/verify-m4.py`. Execution 414015bc-53e4-4f53-ac1b-279d4f62ec30. All non-doc changed files unchanged after start.
- A2 prospective timing is coarse elapsed implementation + verification, including agent/tool latency. Setup/feature/test/pause segments not captured separately; not suitable for comparative speed ranking. A1 clean starter is reproducible historical M3; A1 historical development time not measured, replay gate is not new-project first-run timing. Future comparison must use separately measured replay/controls with familiarity labelled.

- Manual app paths: 16; generated: 3; verification paths: 23. Counts describe diff, not speed or quality.
- Non-doc changed source/lock SHA256 (sorted path, NUL, bytes, NUL): 818293e4790d99783bb9254cd5c5b191ab353ae7c30a742954de71379c7ad9e9
- End hash composer.lock: 9275c21a4c976e566b0e7194ed600e129d15de54796247b785d55faf77dd0da2
- End hash examples/tasks/composer.lock: be589a813bedc4c4f44206bb5a967d6ea0f2071525eb932f92539c36ab4153ff
- End hash examples/tasks/bun.lock: 90ab323b1e63c21e02989fa6a2e71416947985d87fd5197ee5903b223b08e1eb
- End hash examples/tasks/src/generated/contracts.ts: db9eaeeb808b2ca152591e8bd11652159d3d7c6453abeee48a46a77eb25b8380
- End hash examples/tasks/src/generated/pages.ts: 2354e46a389ecc95ffaf92602fd1bcbbb95a1bc1fef888643c02d93f9142d7c3
- End hash examples/tasks/src/generated/routes.ts: 1eac0919af1c10e76e5655cd7db446eb412d909dbf0a2403becfa8b1dd066bd3

- Strict gate finished 2026-11-30T14:04:43Z, exit 0, no signal (319.135 seconds), including immutable historical M3, all current DB/types/M1/M2 gates and fresh audits. Combined output redacted by connector; exit independently confirmed.
- Final monotonic sample: 727440.01701575; elapsed since pre-write sample (includes tests/tool/agent latency and evidence): 1225.101 seconds. Evidence recorded 2026-11-30T14:05:27.217136+00:00.
- Acceptance: A2 implementation and strict gate PASS, review pending. End source digest above; commit not yet created.

## Review correction

Previous A2 strict PASS and source digest refer to the pre-review state. Review fixes change verification only; post-fix non-doc digest: d9c2fb6d50e1dbcbff1183e6544405bb7465510c428e1a6aaca84a2220efc0d1. Targeted gates passed; strict gate remains unconfirmed because fresh Composer audit returned network failure (exit 100). See research/spikes/m4/README.md for exact evidence. Task 12 reopened, comparative timings not measured separately. No dependency changes. Recorded 2026-11-30T14:34:11.459375+00:00.


### Post-review strict acceptance (30.11.2026)

- Complete current `tooling/verify-m4.py` via diagnostic wrapper, execution `6ed6ce74-e4cd-47f5-a5ff-01c02d13023f`: exit 0, no signal, 14:37:34–14:42:56 UTC (321.851 seconds), stdout M4 strict PASS. PHP_CS_FIXER_PHP_DIR=/opt/homebrew/opt/php@8.5/bin and explicit PLAYWRIGHT_BROWSERS_PATH. No gates bypassed; wrapper only captures output and reports diagnostics. Current DB/types/M1/M2 (ownership -O, explicit lifecycle mutation, migrated prebuilt and browser), historical M3, final exact graphs and fresh audits all passed.
- 49 changed/untracked paths checked, no non-doc change since gate start. Post-review digest confirmed: d9c2fb6d50e1dbcbff1183e6544405bb7465510c428e1a6aaca84a2220efc0d1. Independent archive-only and graph check exit 0. First retry failed; successful complete run supersedes it and earlier audit connectivity failure.
- Review PASS; Task 12 accepted; checkpoint 9–12 complete (12/20). A1/A2 segmented comparative timings remain not measured; no speed ranking from coarse elapsed time. No source/lock changes, no logging, no commit/push.
