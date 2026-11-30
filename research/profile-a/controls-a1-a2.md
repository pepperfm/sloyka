# Profile A: control A1/A2 evidence

Date 2026-11-30; operator ChatGPT + Local Workspace, user approves checkpoints. Framework baseline c9938a3 (historical M3 A1 at 5ae2ea43fa067db0c54055d19de2d52f7df28aed). Native Laravel and Nuxt starter bytes/modes/hashes in starter-sources.json. Registry versions and same UI/viewport/scenarios in manifest.json. No nested git, starter installation hooks skipped, no user DBs, no logging. Same host/PHP 8.6.0 (8.5 compatibility baseline), PostgreSQL 17.12, Composer 2.11.1, Bun 1.4.5, Node 24.22.1.

## A1

- Registry probe 8f0d0dce-0eb1-41d5-8ae1-18e4714af093 confirmed Laravel skeleton 13.11.0/framework 13.44.1, Inertia Laravel 3.8.0, Wayfinder 0.1.23, Nuxt 4.7.0 and UI 4.13.1. Skeleton commands in manifest. Nuxt first CLI attempt failed due argument syntax, second native v4 scaffold succeeded.
- Exact setup commands: composer create-project ... --no-install --no-scripts, composer update --no-scripts --no-plugins --no-progress --no-interaction --prefer-dist (b4290e93-559b-4f16-a36f-746ad48cd269, exit 0, 6.799s); bun install --ignore-scripts Laravel (2758f0e0-f6cf-4f57-ac38-2533199c2d52, exit 0, 2.977s), Nuxt (1da834ed-73bb-440f-8f93-36dece42e31e, exit 0, 3.489s). Installs overlap; durations are tool execution, not comparable end-to-end DX timings.
- Laravel native Wayfinder generation, build/typecheck PASS. Initial test command failed without APP_KEY; rerun with ephemeral key: 5ad53ea1-25d6-4ba2-9d1c-a5c8f159a38d exit 0, 25 assertions, one warning. Nuxt prepare/build/typecheck 36e483ef-79bc-4331-850e-20d203f93258 exit 0. First shared browser run failed due Laravel native server router cwd (not business code); corrected to public directory.
- Both actual production A1 browser list/detail 20 canonical demo records PASS: 092afffb-5215-4b41-882e-509b35afdf5f, exit 0; measured monotonic serve/browser/snapshot 1.791s Laravel, 1.473s Nuxt. This is not a dev-launch speed ranking. A1 full snapshots include exact lockfiles; PHP generated bootstrap caches removed as non-source. Restore proof 33132ed5-d35b-4e96-9602-73151e51eee2 exit 0 (69/15 files).
- A1 prospective pure feature/agent/tool/user pause splits not fully measured. Native dev-launch timing not measured in initial run; label later replays separately. Framework historical A1 development time not measured.

## A2

- Laravel A2 started with first code writes 15:04:14 UTC, Nuxt 15:05:29 UTC. Coarse wall-clock/tool records only, overlapping implementation; do not infer relative implementation speed. Both variants implement native DB migration, shared records and isolated CSRF/validation, no auth/SSR/queue. Laravel Query Builder/Validator/Inertia form, Wayfinder native generated route types and explicit manual TS props declaration (no native PHP page props generator discovered). Nuxt native Nitro API read inference and typed pages, nuxt-csurf, pg, node-pg-migrate, Zod. Mutation $csrfFetch generic response manually declared due upstream helper typing. Exact negative static guarantee measurements deferred to A3–A5.
- Common smoke 365576e3-56c2-4a79-b90f-b4a10fc5a459: exit 0, 18 mandatory scenario IDs per variant (54 total); fixture digest 5bfa8210bc1e6a9f648f5cd4ea8de406b2980aec52c50ba6007fcfe115f5f5fc. Actual migration, semantic catalog/constraints, 20 seeded rows, all frozen title/encoding/id cases, max-safe id, CSRF, rollback, recovery, restart, real browser create/complete/XSS, DB unavailable, negative fixture/marker. Smoke uses existing dependencies; not strict.
- First clean run 4663aa75-723f-4a6c-8508-d33b4be997c0 passed framework, failed Laravel composer validate --strict exact SemVer constraints warning. Changed manifest to ^ constraints and composer update --lock, all 112 locked versions unchanged (bd747cd5-203a-4fce-9a8d-0337c2223f7d).
- Second clean run f8f58113-7643-4420-9e68-9f7ac58cf9c0 passed framework and Laravel, Nuxt build/typecheck PASS but fresh bun audit exit 1: GHSA-3g3m-2fjr-6pw4 (glob) and GHSA-g3hv-75wg-m249 (minimatch). Registry latest allowed glob@13=13.0.7, minimatch@10=10.2.6; node-pg-migrate ~13.0.0, readdir-glob ^10.2.2 via archiver/Nitro. Latest native versions already chosen. No compatible patched version inside those ranges. Disposable security experiment 6ae7b8a0-3141-4179-959e-f9436d5dde0c used Bun overrides glob 14.0.7/minimatch 11.0.9: fresh audit/build/typecheck/18 scenarios/native migration down-up exit 0. Applied as explicit out-of-range maintenance exception, not guaranteed compatibility for all uses. Remove when upstream allows patched versions; no downgrades or audit suppression.
- A2 evidence source/lock hashes in baselines/a2-manifest.json; no final speed comparison or go decision. User subjective DX remains not measured.

- Final clean all-variant gate f97a9dbb-3bc7-459d-af7d-ab6354a2de33, exit 0, 55.847s (15:21:38–15:22:34 UTC), command python3 -B tooling/verify-profile-a.py. Frozen versions, lock hashes, actual independent migrations/DB, 18 mandatory IDs per variant, fresh Composer/Bun audits, builds/typechecks, browser and negative controls PASS. No gate skipped. Original framework and historical baseline unchanged. Baseline manifest includes source digest, lock hashes, manual and tracked generated path changes. Untracked native Nuxt .nuxt generation not counted as manual files.

## Familiar A1 replay

- Command python3 -B tooling/replay-profile-a1.py, execution 00f38f46-ed75-4c94-8f4c-e086dc9f9cc3, exit 0. Restore exact A1 snapshot, frozen install, native dev servers, browser 20 rows/list/detail. Monotonic seconds (restore/install/dev-ready/browser): Laravel 0.052/3.508/1.851/1.957; Nuxt 0.048/2.100/3.154/2.860. Replay is familiar, warm-cache, automated, not original A1 feature timing; historical A1 lock may have since-disclosed advisories and is only replayed on trusted local fixtures, not a deployment/security claim. Agent/tool/user pauses and prospective pure feature time not separately measured.
- Task13–16 checkpoint accepted for functional/security/typecheck/browser baseline with explicit security override exception and timing limitations; review pending. No commit/push.

## Review correction baseline

Pre-review vs candidate post-review A2 source hashes (A1 and locks unchanged):

```json
{
  "laravel": {
    "previous": "b4b84efb8e1ad4ab1faa3d9ddb8b3341bff9464aa932902986714470c5e41d9a",
    "current": "44857679790356421f40e8a0ec5a56f6590243f1d3ce51308f614c0dbf7fed65",
    "paths": [
      "app/Http/Controllers/TaskController.php",
      "app/Providers/AppServiceProvider.php",
      "tests/profile-probe.php"
    ]
  },
  "nuxt": {
    "previous": "a92a4267a18a0c5b0dd6f3f5dc5a063ab0ac43b6c0d2d792e2b58580c79b979c",
    "current": "b1457f440ccb86f643c039d86de3cb49ca4677f5d5cc07c813b309244789103a",
    "paths": [
      "app/pages/tasks/[id].vue",
      "server/api/tasks/[id].get.ts",
      "server/api/tasks/[id]/complete.post.ts",
      "server/middleware/01-task-id.ts",
      "server/utils/database.ts"
    ]
  }
}
```

## Post-review fixes (30.11.2026)

- Review reproductions: Nuxt malformed browser id /tasks/1%20 and /tasks/1%0A rendered Task 01; /api/tasks/1%3Fignored returned 200; completion from malformed browser URL changed row 1 (review execution 4a3c0a78-3da4-4d81-ba71-88c2cff5d5d4). Client now rejects decoded noncanonical id before API, page key tracks path, Nitro checks original request target and numeric range. Added browser visible 404/no mutation affordance and raw API GET/POST encoded separator cases inside existing scenario IDs; no profile relaxation. Laravel reads only URL-encoded POST body, not query string (review execution 0f995859-49a4-443e-b7bd-5d38a56e9d48). Concat spacing violations 0 (e02ab281-9d0f-4d02-9bb4-664bd3883432).
- Common HTTP contract now snapshots ordered real DB rows with precise timestamp and allows only the intended changes. Browser checks final seed rows plus one expected completed record; restart and unavailable DB preserve the exact state. Review mutant (74e20854-bf2e-4b6d-96e3-2dc19905f876) originally accepted collateral UPDATE. First strengthened clean run a56b525f-52b3-4322-83cb-925d5f068726 passed all normal variants but rejected broad mutation earlier at nonexistent id; narrowed the test-only mutant to an existing target so the exact successful completion assertion is tested. Final mutation rejected with expected Completion changed unrelated rows, not unrelated error.
- Frozen starter, A1 external snapshot and A2 exact tracked/candidate source set/hash checks are required before acceptance/replay; tool versions checked from actual binaries and PostgreSQL server, installed key native tools and override versions verified. Added three integrity regression tests: rehashed altered snapshot, changed/extra source, wrong tool version. python3 -B tooling/test-profile-a-integrity.py exit 0 (bae766a6-0c08-41b0-8e74-e2f513263a0c combined with git checks). A1 snapshots, all locks and framework app/packages unchanged; candidate post-review A2 hashes above. No security override changes.
- Final clean python3 -B tooling/verify-profile-a.py execution f5b46d3e-b003-4722-b797-8527611d7a36, exit 0, 67.830 seconds (15:43:45–15:44:53 UTC). All 54 normal scenario results, fresh audits/build/typechecks, extra real collateral SQL mutant rejected on exact DB state assertion. No gates bypassed. A1 replay with new integrity guards c6274fc8-2982-4235-9c87-31ea91048272 exit 0; Laravel restore/install/dev-ready/browser 0.059/3.894/1.960/1.828s, Nuxt 0.054/2.621/3.367/2.940s. Familiar warm-cache replay, not comparable development timing. Full strict M4 integration remains Task19.
- Tasks 13–16 remain checked (16/20); repeat review pending. No commit/push, no global DB changes or logging. Existing comparative timing limitations and temporary Nuxt security exception remain.

- Pre-commit whitespace-only correction: staged diff detected a whitespace-only line in Laravel phpunit.xml:27 (previously untracked). Removed indentation from that blank line; XML tokens unchanged, no application or dependency changes. A2 Laravel source digest 44857679790356421f40e8a0ec5a56f6590243f1d3ce51308f614c0dbf7fed65 -> d838eed8bbc4c126e88ac4cb5dae8019f894e9fe556598a044e160bb00d2e70b.
