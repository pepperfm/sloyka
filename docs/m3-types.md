# M3 — dev-only typed contracts

## Использование

В самостоятельном Tasks consumer:

~~~sh
cd examples/tasks
composer install
php bin/types-generate
php bin/types-generate --check
~~~

`--check` возвращает ненулевой exit code при отсутствующих, устаревших или лишних файлах и ничего не пишет. Generated artifacts коммитятся. Проверять их до регенерации в CI; production использует prebuilt assets и `composer install --no-dev`. CLI без dev vendor завершается с понятной ошибкой. Root vendor не используется как fallback.

## Композиция и явный экспорт

`Example\Tasks\TaskApplication::configure($root, $storage, $devOrigin)` возвращает общий builder. HTTP bootstrap передаёт request-independent runtime config из окружения и вызывает build(), CLI вызывает declare() без чтения runtime config. `type-exports.php` загружается только CLI. Определяет список DTO (class + TS alias), named route names и typed pages (component + csrf policy). Page DTO должен быть в allowlist и совпадать с frozen page metadata. Literal page нельзя выдать за typed page. ExportSelection принимает только списки с точными ключами, строковыми именами и настоящим bool csrf; coercion отсутствует. PageRegistry хранит каноническое имя класса ReflectionClass, как PageResult.

На checkpoint 5–8 реальный Tasks UI ещё использует literal page maps. CLI экспортирует TaskData, CreateTaskWire, три named routes и пустой PageMap. Typed Index/Show проверяются на отдельном fixture с той же composition factory. Переход реальных страниц и их Vue imports — Tasks 9–12.

`Framework\Types\ContractGenerator` читает Declarations и ExportSelection, не вызывает build/get и возвращает три файла в памяти. Spatie transformer 3.3.1 используется через explicit provider и upstream writer, без самостоятельного PHPDoc/TS compiler, discovery и runtime attributes. PHP properties/PHPDoc — canonical shape; explicit toArray() обязан ему соответствовать, что проверяется actual Inertia JSON fixtures. Допустимы non-null native string/bool/int (JS-safe integer), nested explicitly exported DTO, native array с PHPDoc list<scalar-or-DTO>. Не поддерживаются arbitrary maps, union/nullable/optional, float, enum, raw/override attributes, generic DTO, arbitrary objects. PHPDoc scalar overrides запрещены. Private properties не экспортируются; public secrets автоматически не распознаются, allowlist и code review обязательны. Errors всегда object с optional keys, csrf только на явно выбранной странице. Зарезервированные errors/csrf запрещены в PageProps.

Routes: frozen named GET/POST metadata и native class-method reflection. Root / или ASCII segments [A-Za-z0-9_-]+, обязательные placeholders, positive JS-safe int с [1-9][0-9]* или ASCII slug с [A-Za-z0-9_-]+. Closure, host/base path/query, arbitrary constraints, dot/percent/encoded separators вне профиля. Discriminated union кортежей сохраняет связь имени и параметров; exact own keys и runtime scalar guard защищают JS callers и структурно типизированные variables. PHP UrlGenerator, native matcher и argument resolver остаются oracle. Helper не заменяет authorization. Публичные RouteName, RouteCall и route() одинаково доступны для пустого, статического, динамического и смешанного наборов. PHP matcher сохраняет порядок декларации: если маршруты пересекаются, URL по имени не гарантирует выбор этого обработчика при наличии более раннего совпадения. Helper не является вторым matcher.

## Запись файлов

`GeneratedFiles` владеет только src/generated/{contracts.ts,pages.ts,routes.ts}. Другие entries, symlinks, hardlinks и файлы без generated header отклоняются. Project root передаётся как канонический абсолютный путь (realpath); завершающие разделители допустимы только для реального пути. Относительные пути, dot segments и пути через symlink, включая alias/, отклоняются. CLI получает root из собственного __DIR__. Все три результата вычисляются и валидируются до записи, затем изменённые файлы полностью staging-ятся в той же директории и заменяются rename. Атомарность только per-file, **не транзакция трёх файлов**. Если rename прервался после первого файла, исправить причину и повторить generation; --check обнаружит неполный набор. При аварийном завершении процесса возможны .types-* staging leftovers; после инспекции удалить только собственные временные файлы и повторить. Не запускать одновременно несколько writers, директория проекта считается доверенной (не обещаем защиту от конкурентной подмены filesystem другим процессом).

## Проверки

- `python3 -B tooling/verify-types.py`: clean standalone dev consumers в двух абсолютных paths, lock hashes, stale/missing/extra negative CLI, отдельный no-dev consumer, actual JSON/TS route parity, четыре варианта route export и generated Vue SFC build/typecheck и negative template diagnostic.
- `vendor/bin/phpunit tests/Contract/Types`: cold composition, metadata equality, explicit opt-in, unsupported shapes, path ownership и symlink/hardlink protections.
- `PHP_CS_FIXER_PHP_DIR=/opt/homebrew/opt/php@8.5/bin python3 -B tooling/verify-m2.py`: старые runtime/browser regressions.

PHP 8.6: upstream Spatie spl_object_hash() deprecation известен, generation работает; предупреждение не подавляется. Production graph не содержит generator/Spatie/Illuminate. Полный strict M3 относится к Tasks 13–16.
