# M3: исследование typed contracts

Дата: 30.11.2026. Baseline: afbf7a0. PHP 8.6.0, Composer 2.11.1, Bun 1.4.5.
Решение: [ADR 0005](../../../docs/adr/0005-typed-contracts.md).

## Task 1 — standalone transformer

Первая попытка update exit 100, curl error 28 (Packagist и IPv4 SSL timeout); после восстановления сети update exit 0. Composer show --all: latest stable 3.3.1, manifest ^3.3. Clean install, validate --strict, check-platform-reqs, audit --locked, PHPStan 8 PASS. Upstream docs и installed source API проверены; полный upstream suite не запускался. PHP 8.6 deprecation spl_object_hash() в TransformedCollection.php не подавляется; generation exit 0, vendor без патчей.

Explicit provider/FlatModuleWriter: alias, nested list, enum union, nullable vs optional. Negative modes mixed/unknown, raw/ordinary type overrides, missing reference, flat name collision exit nonzero с конкретными сообщениями, prior output bytes unchanged. Two outputs identical; wire generation byte-identical across two distinct source roots. Изолированный vendor. Clean baseline frontend, frozen Bun install (279 packages), Vite 8.4.0 build, vue-tsc 3.3.14/TS 6.0.3. Actual Index.vue использует generated import и useForm с mutable mapped form state, nonexistent template field → TS2339. Production example не изменён.

## Task 2 — wire

Actual PageResult/InertiaRenderer: 13 positive checks / 14 rejected shapes. Safe integer bounds, finite float, decimal/date strings, explicit nested DTO/enum scalar export, optional absent/present-null, empty [] list, nonempty map, private field, errors object/CSRF. Reject unsafe integers, nonfinite, arbitrary objects/raw enum/date/DTO, invalid UTF-8, reserved keys, mixed map, recursive/uninitialized DTO.
Generated types реальных TaskData/CreateTaskInput и probe WireIndex/WireShow: настоящий JSON → TS object literal satisfies. Mismatch key → TS2353 label, PHPDoc list<string> vs actual numbers → TS2322; privateValue отсутствует в generated type и JSON. Это bounded fixtures, не proof arbitrary toArray(). Protocol errors: Partial<Record<string,string>>, отрицательная compile-time проверка небезопасного trim() отсутствующего ключа. Minimal profile: string/bool/safe int/list/nested explicit DTO; остальные типы не принимаем автоматически. Empty nested {} не поддерживается, protocol errors отдельно.

## Task 3 — route parity

Actual Tasks registry + slug fixture, explicit allowlist исключает closure с arbitrary PCRE. 7 accepted: PHP UrlGenerator, native full registry matcher, ArgumentValueResolver и TS helper согласованы; 40 rejected JS calls (32 parameter/name cases + 8 unsafe literal paths), 7 negative route compile-time controls (including union names). Native unknown/missing rejected, extra params дают query, исключённый из TS subset. Native URI matrix asserted: 18 native rejections, query exception to subset, 3 wide integer URLs accepted by PHP generator but excluded in JS; overflow rejected by ArgumentValueResolver. 8 unsafe literal metadata cases and explicit closure export rejected. Positive safe int и ASCII slug; root mount only. Exact own keys, getter/prototype/symbol/extra args rejected. Production reader — frozen metadata; PHP class-method reflection без controller instantiation. No arbitrary regex translation.

## Task 4 — cold seam

ApplicationBuilder::declare() при отсутствующих storage/public/build путях: 3 routes, 2 literal pages. Same snapshot after build, registry metadata и реальный Tasks bootstrap совпадают. Throwing runtime factory sentinel активен; declaration не разрешает controller/services. В export mode typed page fixture + actual routes формируют frozen snapshot без build/get; isolated transformer выбирает page classes из него, а cold route export формирует три route records до создания native parity oracle. TypeScript сравнивает cold route data с oracle; typed wire fixtures используют тот же page declaration file. В Task 5 вынести shared composition factory вместо research-only composition. Dev-only packages/types и output policy в ADR.

## Воспроизведение

Из корня (root vendor M2 для runtime oracle):
- bash research/spikes/m3/transformer/verify.sh (clean dev Composer + frozen frontend copy; generated TS / JSON / SFC / routes).
- php research/spikes/m3/contracts/verify-wire.php
- bash research/spikes/m3/routes/verify.sh (standalone требует M2 frozen node_modules; combined runner передаёт tsc из чистого frontend).
- t=$(mktemp -d); php research/spikes/m3/verify-declarations.php "$t/missing"; rmdir "$t"
- vendor/bin/phpstan analyse --level=8 --no-progress research/spikes/m3/contracts research/spikes/m3/routes/oracle.php research/spikes/m3/verify-declarations.php

Root PHPUnit 193 tests / 674 assertions PASS. M2 runtime packages/manifests/locks неизменны. Strict M2/M3 gate и browser regressions ещё не запускались: production integration Tasks 5–16. No runtime logging.

## Lock graph

19 dependencies + 1 require-dev (PHPStan) внутри isolated dev tool; не production.

| Package | Version | License |
| --- | --- | --- |
| illuminate/collections | v13.44.1 | MIT |
| illuminate/conditionable | v13.44.1 | MIT |
| illuminate/contracts | v13.44.1 | MIT |
| illuminate/macroable | v13.44.1 | MIT |
| jetbrains/phpstorm-stubs | v2026.2 | Apache-2.0 |
| nikic/php-parser | v5.10.0 | BSD-3-Clause |
| phpstan/phpdoc-parser | 2.5.1 | MIT |
| psr/container | 2.0.2 | MIT |
| psr/simple-cache | 3.0.0 | MIT |
| roave/better-reflection | 6.75.0 | MIT |
| spatie/file-system-watcher | 1.2.1 | MIT |
| spatie/laravel-package-tools | 1.93.3 | MIT |
| spatie/php-structure-discoverer | 2.4.4 | MIT |
| spatie/typescript-transformer | 3.3.1 | MIT |
| symfony/finder | v8.2.0 | MIT |
| symfony/polyfill-php84 | v1.43.0 | MIT |
| symfony/polyfill-php85 | v1.44.0 | MIT |
| symfony/polyfill-php86 | v1.43.0 | MIT |
| symfony/process | v8.2.0 | MIT |
| phpstan/phpstan | 2.3.7 | MIT |

Lock SHA256: 9563b5e33d3a2a0fbb2358f129d2556e2c7dd8556eff91d556495a238d8239bf
