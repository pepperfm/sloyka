---
name: sloyka-console
description: Use Bake CLI to generate Sloyka application classes, run local servers, type generation and migrations. Use when scaffolding or operating a project.
---

# Bake
В корне приложения запускай php bake list и php bake help <command> для точных доступных опций.
- php bake serve — HTTP/prebuilt assets; php bake dev — Vue + Vite; --debug только локально. Порты меняются опциями из help.
- php bake make:controller Admin/NoteController, make:middleware Authenticate, make:model Note, make:service NoteService, make:repository NoteRepository, make:dto NoteProps, make:page Notes/Index (Vue).
- PascalCase, имя целиком, вложенность через /. Генератор не перезаписывает существующий файл и не регистрирует маршруты/DI/exports. После генерации явно подключи декларации.
- php bake types:generate, types:generate --check и migrate, migrate:sync, migrate:status доступны только при соответствующих модулях/конфигурации.
- php bake ai:install и php bake ai:update устанавливают/обновляют локальные навыки. Не редактируй vendor.
Внутренние server router, typegen и migration runners принадлежат Console; не копируй их в корень или bin приложения. Bake — прикладной CLI entrypoint.
