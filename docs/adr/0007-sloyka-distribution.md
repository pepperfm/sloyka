# ADR 0007 — Дистрибуция Sloyka и CLI

Дата: 30.11.2026. Статус: принято для локальной реализации M4.1 (Milestone A: NARROW). Публикация новых пакетов запрещена до отдельного решения пользователя.

## Решение

Монорепозиторий pepperfm/sloyka — единственный source of truth. Корневой composer.json остаётся dev harness. При релизе формировать отдельные package-root manifests и автоматически синхронизировать release repositories, без самостоятельной разработки в них. В первой итерации сохраняем PHP namespace Framework и текущие внутренние manifests/lockfiles M4. Публичные Composer IDs: pepperfm/sloyka-{core,http,routing,frontend,session,database,types}. Трансформация internal require/require-dev/conflict/replace/provide/suggest сохраняет constraints и отклоняет коллизии. Версия 0.1.0 в локальном fixture; внутренние constraints пока исходные. Синхронный release version для всех модулей; правила обновления диапазонов и автоматизированный split/push проверяются в release gate отдельно.

Installer: отдельный пакет pepperfm/sloyka-installer, будущий каталог installer/, шаблоны installer/templates/{http,vue}; шаблоны поставляются с installer той же версии. Отдельный pepperfm/sloyka-app или root aggregate пока не нужен. Composer binary sloyka. Preset HTTP не устанавливает Bun/DB; Vue preset — существующая Inertia/Nuxt UI/PostgreSQL композиция. Поддерживаемые параметры: new NAME --preset=http|vue --yes --no-interaction (неинтерактивно обязательны имя, preset, согласие; дополнительные toggles и DB configure-only уточняются в Task 8). Не выполнять миграции, provisioning и global installs автоматически. Обычный composer install не запускает wizard.

## Evidence

Сборка tooling/build-sloyka-dist.py: конкретный Git commit, только regular blobs composer.json и src/*.php (рекурсивно), плюс шаблон types/resources/templates/route-helper.ts.tpl (в исторических snapshot — types/src/route-helper.ts). SHA-256 и snapshot.json, Composer ZIP shasum; локальный registry file URI исключительно для проверки. Источники consumer manifests, lockfiles, графов и приложения извлекаются из того же коммита. Тесты: tooling/test-sloyka-dist.py; tooling/verify-sloyka-dist.py. Исторический baseline M4: 53efe09 (строгая проверка на архиве предусмотрена Task 9).

| Profile | runtime | dev |
| --- | ---: | ---: |
| Core | 5 | 0 |
| HTTP | 21 | 0 |
| Frontend | 22 | 0 |
| Database | 10 | 0 |
| Tasks | 33 | 26 |
| Eager aggregate | 43 | 0 |

Split сохраняет физические границы модулей и dev-only types/migrations. Eager aggregate со всеми обязательными зависимостями проигрывает; suggest-only aggregate мог бы отложить зависимости, но не обеспечивает автоматически корректные обязательные зависимости отдельных модулей. Не добавляем custom resolver. Издержки split — семь release package roots и installer, синхронные версии и автоматизация. Это обоснованное решение, не замер стоимости сопровождения. Установки в пустых каталогах с read-only warm Composer cache и frozen M4 external metadata: около 0.7–1.1 s split profile, 1.7–1.8 s aggregate; не измерен cold network install. Публичные IDs вернули 404 при проверке 30.11.2026, не зарезервированы. Реальный Packagist resolution/remote split/clean registry install остаются Task 9/11/12.

CLI spike: laravel/prompts 0.3.28 и Symfony Console 8.2.0, PHP ^8.5, ext-pcntl/posix/mbstring; без отдельной зависимости Symfony Process и без Laravel Framework. PHP 8.5 rich PTY; Prompts 0.3.28 вызывает deprecation на PHP 8.6+ при ReflectionMethod::invoke для static метода; version-specific Symfony Console fallback, не подавлять ошибки. Повторно проверять rich PTY при смене lockfile. ProgressIndicator без fork-spinner. OwnedProcess — эксперимент POSIX process group, handshake, подтверждение завершения, cancel/timeout. Не обещает остановку произвольно отсоединённых процессов (setsid/daemon); при неподтверждённом завершении не удалять staging. Не заявлять Windows support. Реальные Composer/Bun subprocess workflows и staging проверяются при реализации installer.

## Границы публикации

30.11.2026 пользователь согласовал MIT для собственного кода; upstream notices есть, полный лицензионный аудит и release allowlist installer/starter предстоят. Предварительный scan истории уже выполнен, не равен полноценному security review. Пользователь разрешил push основного development repository; теги и release repositories не входят в текущее разрешение. Task 2 остаётся незакрытой в части лицензии/финального аудита и не блокирует локальную разработку. M5–M7 вне scope.
