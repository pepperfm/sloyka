# ADR 0005 — PHP-first typed contracts и named routes

**Статус:** принято; dev-only generator Tasks 5–8 закоммичен (e2c34ad); реальные typed Tasks pages и Vue integration закоммичены в Tasks 9–12 (50255ca, review WARN без блокеров); M3 закрыт 30.11.2026, final review без блокеров и strict verify PASS.
**Дата:** 2026-11-30.

## Решение

Standalone spatie/typescript-transformer 3.3.1 (MIT) для dev/CI. Explicit provider получает allowlist классов, использует upstream ClassTransformer/EnumTransformer и FlatModuleWriter, без directory discovery, обязательных runtime-атрибутов и Laravel-адаптера. Отдельные Illuminate dependencies только в dev graph. PHP 8.6.0 выдаёт upstream deprecation spl_object_hash(), generation exit 0; предупреждение не подавляем, vendor не патчим. PHP ^8.5 сохраняется.

Реализован один reusable dev-only пакет packages/types, поскольку самостоятельному consumer Tasks нужен собственный Composer dev install, а не root vendor. Зависимости ограничить реально используемыми API. Runtime пакеты не импортируют генератор.

## Wire

Canonical source — явно выбранные public typed DTO properties и PHPDoc list<T>. PageProps::toArray() остаётся явным экспортом с совпадающими именами и типами ключей. Доказанный минимальный профиль — string, bool, JS-safe int, list<T> (включая []), вложенный TaskData и две Tasks pages. Wire формы title:string из CreateTaskInput под отдельным именем, raw validation не меняется. Client-only mutable form state получается из generated readonly type. Generated flat named types совместимы с defineProps/useForm. Page-specific protocol props отдельно: errors всегда object с optional keys (Partial<Record<string, string>>), сам errors обязателен; csrf только на соответствующей странице.

Nullable/optional, enums, float, map, date/decimal string исследованы отдельно; автоматическую поддержку не обещаем. Пустая nested map не представима существующим serializer как {}, arbitrary objects запрещены. Private fields не включаются в типы; allowlist/review обязательны, семантически секретный public field автоматически не распознаётся. Unsupported nodes (Any/Unknown/Raw), непроверенные TypeScript type overrides, missing references и collisions — generation error до записи. Проверять реальные JSON fixtures через satisfies; произвольный toArray() статически не выводим, runtime schema engine не вводим.

## Routes и декларации

Читать frozen Declarations::metadataFor('routing','routes') / ('frontend','pages') из общего ApplicationBuilder, без второго registry. Shared composition factory реализована в Example\Tasks\TaskApplication (Task 5). Генератор не вызывает build/get и не требует session directory, manifest, DB или production secrets. Cold probe: равенство literal metadata с фактическим bootstrap; отдельный typed page fixture и actual routes формируют frozen snapshot без build/get. Из одного snapshot isolated transformer выбирает page classes, cold route export формирует три route records до native parity oracle. Throwing sentinel проверяет отсутствие runtime resolution. Shared production composition и page-map generation реализованы в Tasks 5–8; реальные typed Tasks pages реализованы в Tasks 9–12.

Route export — явный allowlist, только name/method/path/required parameter profile. Native class-method reflection сверяет имена и scalar types, не инстанцирует handler. Closure и произвольный PCRE исключены. Root-relative subset: ASCII literal path, mandatory positive JS-safe int с [1-9][0-9]*, ASCII slug с [A-Za-z0-9_-]+. Разрешены только root / или ASCII segments [A-Za-z0-9_-]+ и обязательные placeholders на этапе декларации. Проверять literal segments и итоговый URL для всех маршрутов (включая без параметров), native matcher parity; exact own keys и runtime scalar guard обязательны. Сигнатура — discriminated union кортежей [name, params?], чтобы union имени не терял обязательные параметры. TypeScript structural typing не исключает extra keys в переменных. Query, host, base path, dot/encoded separators, Unicode и произвольные constraints остаются PHP-only. Никакой второй router, matcher или auth logic.

## Output

Committed generated contracts.ts, pages.ts, routes.ts; non-mutating --check и fresh deterministic compare. Validation до записи; фактическая atomicity/owned paths в Task 8. Runtime --no-dev сохраняет прежний graph и работает с prebuilt assets. Tasks 5–8 закоммичены (e2c34ad); Tasks 9–12 закоммичены (50255ca); strict M3: tooling/verify-m3.py, frozen name/version graphs, source artifact hashes и полный M2 regression. Финальные review и strict verify завершены; M3 закрыт. Подробности CLI и per-file atomicity: [m3-types](../m3-types.md). Evidence: [M3 spike](../../research/spikes/m3/README.md).
