# Profile A — Nuxt / Nitro + Nuxt UI

Nuxt 4.7.0, Vue 3.5.46, Nuxt UI 4.13.1, Node 24.22.1, Bun 1.4.5. SPA client + native Nitro server; SSR disabled. File routes/typedPages, inferred useFetch reads, nuxt-csurf, pg, Zod, node-pg-migrate. Без auth, queue, custom route generator.

Из корня framework: `python3 -B tooling/verify-profile-a.py --variant nuxt`. Runner владеет PostgreSQL/socket и проверяет identity. Native команды:

```sh
bun install --frozen-lockfile
bun run build
bun run typecheck
```

Перед migration/runtime задать PROFILE_DB_HOST/PROFILE_DB_PORT/PROFILE_DB_NAME/PROFILE_DB_USER/PROFILE_DB_PASSWORD. Для CLI owner role `node bin/migrate.mjs up`; metadata schema task_migrations должна быть подготовлена owner. Runtime role не выполняет DDL. Никаких default credentials. Для локального HTTP runner задаёт PROFILE_ORIGIN=http://127.0.0.1:45180, NITRO_HOST=127.0.0.1, NITRO_PORT=45180, NITRO_CSURF_HTTPS=false, NITRO_CSURF_COOKIE_KEY=csrf; production server `node .output/server/index.mjs`. HTTP CSRF settings только для loopback acceptance; не production deployment recipe. DB pool закрывается на Nitro close hook.

См. [общий контракт](../../profile-a/README.md).

## Security exception

Bun overrides glob 14.0.7 and minimatch 11.0.9 address the fresh audit findings GHSA-3g3m-2fjr-6pw4 / GHSA-g3hv-75wg-m249. Latest native dependencies still declare vulnerable ranges for those branches. This crosses declared major ranges in node-pg-migrate/readdir-glob, so it is an explicit temporary maintenance burden, not guaranteed compatibility for every upstream use case. Verified in independent copy: fresh audit, build/typecheck, all 18 profile scenarios, migration down/up. Remove overrides when upstream ranges support patched versions. No framework/UI downgrade.
