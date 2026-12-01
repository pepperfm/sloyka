# Roadmap

> Навигация по проекту; канонические задачи и критерии приёмки находятся в [implementation-plan.md](../implementation-plan.md). Здесь не ведётся второй независимый список задач.

- [x] Концепция, DX, исследование компонентов, архитектурный эскиз и общий план подготовлены.
- [x] M0 — технические пробы DI и HTTP; зафиксированы решения и воспроизводимые тесты.
- [x] M1 — Core и минимальное HTTP-приложение.
- [x] M2 — сквозная Vue/Nuxt UI страница и форма.
- [x] M3 — PHP→TS контракты и генерация маршрутов.
- [x] M4 — PostgreSQL и сравнение DX по локальному однопользовательскому профилю A.
- [x] Milestone A — NARROW (30.11.2026): пользователь выбрал пробное локальное приложение.
- [ ] M4.1 — Sloyka: installer, starter и первая публичная экспериментальная дистрибуция (NARROW). [План](plans/m4-1-sloyka-installer.md).
- [x] M4.2 — Application Architecture & Developer Experience (NARROW; technical acceptance PASS, final checkpoint commit pending). [План](plans/m4-2-application-architecture-dx.md).
- [ ] M5 — многопользовательский сценарий и безопасность (после Milestone A).
- [ ] M6 — Console/Queue/SSR и другие расширения по потребности; профиль B после auth/ownership и очереди.
- [ ] M7 — модульная дистрибуция, CI, лицензирование и production gate.

**Текущая фаза:** M0 закрыт 28.11.2026: Tasks 1–15, review/fix и strict verify PASS. Чистые установки, SAPI, metadata, ADR 0001–0003 и Evaluation protocol подтверждены. M1 Core/HTTP закрыт 29.11.2026: Tasks 1–4 закоммичены (ded4d33, review PASS); Tasks 5–8 закоммичены (c0650a1, review PASS); Tasks 9–12 закоммичены (6c62f89, review PASS); Tasks 13–16 реализованы, финальный review/fix и strict verify PASS: 151 PHPUnit tests / 470 assertions, 9 runner tests, 21 SAPI requests. M2: Tasks 1–4 research checkpoint завершён, review PASS; Tasks 5–8 frontend package реализован, strict M1 verify PASS (183 tests / 646 assertions), review PASS; Tasks 9–12 session package и PHP tasks example реализованы, 193 tests / 674 assertions, clean consumer/SAPI PASS, strict verify PASS (all online audits), review PASS; Tasks 13–16: Vue/Nuxt UI tasks UI и production/dev browser contracts реализованы (7 production + 2 dev, PASS), final review PASS; Tasks 17–20 реализованы: независимые graphs 5/21/22/29 (dev=0), prebuilt-only SAPI, strict M2 gate дважды PASS, 193 PHPUnit / 674 assertions, 9 M1 + 12 M2 runner tests (после re-review fixes), 7 production + 2 dev Chromium, mandatory negative browser/cleanup PASS. M2 закрыт 30.11.2026: 20/20, final review и strict verify PASS на PHP 8.6.0 (style-check PHP 8.5.13); все review fixes приняты. M3: Tasks 1–4 закрыты (00b97b9); Tasks 5–8 закрыты (e2c34ad); Tasks 9–12 закрыты (50255ca); Tasks 13–16 реализованы; M3 закрыт 30.11.2026: 16/16, final review WARN без блокеров, замечание исправлено, финальный strict verify PASS (exit 0). Статусы сверяются с evidence и основным планом, а не с количеством написанных файлов.

**M4 (technical acceptance PASS):** Tasks 1–20 реализованы, DatabaseModule и persisted Tasks, Profile A 54/54, A3–A5 replay PASS всех трёх вариантов, walkthrough A4 smoke PASS 3/3. Task 19: два независимых strict M4 exit 0; Task 20: evidence/docs synchronized. M4 закрыт 30.11.2026. [План](plans/m4-postgresql-dx.md), [evaluation](../research/evaluation.md). Milestone A: NARROW. M5–M7 отложены до реальной потребности и повторной оценки.

**M4.2 (technical acceptance PASS, 01.12.2026):** 20/20 tasks; clean HTTP/Vue starters, explicit composition, Bake generators, local diagnostics and verified developer handbook. Final strict gate 14/14 exit 0, including two independent release-shaped installs of both presets, current M1–M3/DB, browser and public audits. No publication; M4.1 remains open, M5–M7 deferred. Final checkpoint review/commit pending. [Evidence](plans/m4-2-application-architecture-dx.md).
