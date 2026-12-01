# AI-навыки Sloyka

После установки Composer-зависимостей:

    php bake ai:install
    php bake ai:update
    php bake ai:install --agent=claude
    php bake ai:update --agent=claude

По умолчанию Codex (.agents/skills/), для Claude Code — .claude/skills/.
Навыки берутся из установленных пакетов resources/ai/skills/<name>/SKILL.md.
HTTP starter получает пять навыков (development, testing, http, routing, console), Vue — девять (дополнительно inertia, session, database, contracts).
Команды не запускают bootstrap приложения, не подключаются к БД и не используют сеть. При установке не перезаписываются уже существующие навыки; обновление заменяет только неизменённые управляемые файлы. Контрольные суммы хранятся в .sloyka-skills.json в каталоге skills. Если пакет удалён, прежний навык сохраняется с сообщением о ручной проверке. AGENTS.md не изменяется. Если навыки хранятся в Git, коммитьте их вместе с manifest.

Поддерживайте примеры в ресурсах соответствующего модуля при изменении его API. Split-архивы включают SKILL.md из того же committed snapshot, что и PHP-код. Не копируйте навыки в src и не добавляйте AI-зависимости в runtime.
