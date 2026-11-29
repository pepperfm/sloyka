# Tasks — серверный пример M2

PHP 8.5, Composer, native files sessions. Vue UI будет добавлен в Tasks 13–16.

```bash
cd examples/tasks
composer install
mkdir -p storage/sessions
chmod 700 storage/sessions
TASKS_VITE_ORIGIN=http://127.0.0.1:45173 php -S 127.0.0.1:8080 -t public
```

Явный dev origin нужен только для будущего Vite dev server; пока HTML/JSON можно проверять без JS.
Production ожидает настоящий public/build/.vite/manifest.json, не переключается в dev автоматически.
Для отдельного теста использовать TASKS_SESSION_DIR вне public. GET /tasks выдаёт token в props.csrf, POST /tasks принимает X-CSRF-Token и JSON object либо URL-encoded body. В title — до 200 Unicode codepoints после trim; остальные поля игнорируются. Invalid field → 303 /tasks, JSON syntax/type → 400, unsupported media → 415, CSRF → 403. Нет auth/DB, только demo state.

## Проверки

Из root: composer test, composer analyse, composer style:check; python3 tooling/verify-m1.py проверяет также tasks consumer и native lifecycle. Server-only тест использует disposable manifest, не готовый Vue build. Storage directory должна быть отдельной и доступной только процессу приложения (0700). Native files не дают транзакционного rollback при ошибке записи; safe 500, отсутствие cookie и cleanup гарантируются в проверенном сценарии.
