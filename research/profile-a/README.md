# Profile A: три независимых реализации

Критерии заморожены в [spec.md](spec.md), точные версии и обязательные 18 сценариев — в [manifest.json](manifest.json). Общая модель: 20 fixtures, PostgreSQL, Tasks list/detail/create/complete, Nuxt UI, browser viewport 1280×800. Не сравниваем различия в HTTP-протоколах как дефект: Laravel и Framework используют Inertia, Nuxt — native Nitro API + SPA. Никаких изменений существующих пользовательских проектов.

## Запуск

Из корня framework:

```sh
python3 -B tooling/verify-profile-a.py
```

Требуются записанные версии PHP/Composer/Bun/Node/PostgreSQL, Chromium Playwright из кеша примера Tasks (или explicit PLAYWRIGHT_BROWSERS_PATH). Runner создаёт свои временные копии и отдельные disposable DB, запускает native migrations, проверяет actual identity, fixture digest и schema semantics, clean installs, frozen locks, fresh audits, native typechecks, HTTP/Chromium, restart и negative controls. Нет внешней БД, Docker, nested git или production deploy. При недоступности registry/audit gate не считается PASS.

`--variant framework|laravel|nuxt` — проверка одного варианта. `--smoke-existing` — только диагностическая функциональная проверка на уже установленных зависимостях/сборках, не strict acceptance. Не использовать её для финальной приёмки.

## Baselines

- Framework A2: c9938a3. A1: immutable M3 5ae2ea43fa067db0c54055d19de2d52f7df28aed, историческое время не измерено.
- `starter-sources.json`: оригинальные native skeleton bytes, mode, hashes. Laravel official skeleton exact 13.11.0, Nuxt create 4.1.1 template v4; template captured because mutable upstream.
- `baselines/*-a1.json`: реальные работающие A1 после install/build/first browser. Воспроизведение в новом пустом каталоге: `python3 -B tooling/restore-profile-baseline.py research/profile-a/baselines/laravel-a1.json /tmp/unique-a1-copy`. Затем install по locks, build/typecheck. Не использовать существующий каталог.
- A2 source manifest фиксируется отдельно; будущие A3–A5 применяются только на независимых копиях.

## Native tools

Laravel: official empty skeleton (не auth starter), query builder, Validator, migrations, session CSRF, Inertia, Wayfinder + Vite plugin. Wayfinder v0.1.23 генерирует маршруты; Inertia Laravel 3.8.0 не обнаружил штатной команды генерации page props в `artisan list`, поэтому TS page interface объявлен явно. Это не статическая PHP→TS гарантия. [Installation](https://laravel.com/docs/13.x/installation), [Wayfinder](https://github.com/laravel/wayfinder).

Nuxt: native create template v4, typed pages и Nitro response inference, upstream nuxt-csurf с SSR=false, pg, node-pg-migrate, Zod. Не добавлен искусственный named-route API или ручной генератор; mutation helper $csrfFetch требует явной generic response там, где upstream не сохраняет Nitro inference. [Nuxt init](https://nuxt.com/docs/4.x/api/commands/init), [Nuxt Csurf](https://nuxt.com/modules/csurf).

Нативные scaffold diagnostics оставлены; для acceptance Laravel APP_DEBUG=false, LOG_CHANNEL=null. Не добавлено прикладное логирование. Runtime config/credentials передаёт только runner, owner/migration и runtime роли разделены. Nuxt SPA HTTP page shell может быть 200 при missing resource: 404 проверяется у native Nitro resource и пользовательского error screen, не приравниваем оболочку к серверному Inertia ответу.

Измерения в evidence являются агентским экспериментом. Раздельные pauses и чистое сопоставимое время разработки не измерены полностью; не делать ranking по LOC, единичному elapsed или этим неполным данным.

## Review regression gates

Перед приёмкой и A1 replay обязательны внешние SHA256 starter/A1 snapshot, точный набор и хеши A2 source files, реальные версии PHP/Composer/Bun/Node/PostgreSQL. Clean acceptance дополнительно проверяет pinned native tooling и security override versions. `python3 -B tooling/test-profile-a-integrity.py` — отрицательные проверки source/snapshot/tool drift.

В существующих 18 scenario IDs усилены проверки: полный ordered snapshot PostgreSQL (включая точность timestamp), точный допустимый diff при create/complete, неизменность всех записей при rejected input/CSRF/ID/host и браузерной приёмке. Browser проверяет error screen/404 для malformed URL, а API — raw encoded delimiters. Дополнительный clean Nuxt mutation control в отдельной копии намеренно завершает другую строку при успешном UPDATE: acceptance обязан отклонить его с точной диагностикой `Completion changed unrelated rows`. Тест не меняет A2 baseline, не добавляет новых обязательных scenario IDs и не выполняется в smoke-existing.
