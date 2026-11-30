# Profile A: контракт M4

30.11.2026, до реализации контролей. Родитель: research/spikes.md, Evaluation protocol. Не менять критерии по итогам сравнения.
Framework (M3 5ae2ea43fa067db0c54055d19de2d52f7df28aed), Laravel + Inertia, Nuxt/Nitro. Один компьютер, PostgreSQL 17.12, Nuxt UI 4.13.1 (registry, окончательно проверить clean installs). Отдельная disposable DB на вариант, одинаковые schema.sql/fixtures.sql. Штатные средства разрешены.

- Список по id ASC, карточка /tasks/{id}; создание, идемпотентное завершение, без удаления и общего редактирования. 20 строк, IDs 1–20, 6 завершённых, timestamp UTC с минутным шагом; новый id 21.
- id: положительное целое 1..9007199254740991, JSON number; bigint/numeric не через float. URL только десятичное целое без знака, ведущих нулей и дробей; отсутствующий/невалидный id -> 404, без SQL overflow. completed: JSON boolean.
- title: только строка с валидным UTF-8/Unicode scalar values, reject NUL и lone surrogate до SQL. Trim исключительно Unicode White_Space: U+0009..000D, U+0020, U+0085, U+00A0, U+1680, U+2000..200A, U+2028..2029, U+202F, U+205F, U+3000. FEFF/200B не удаляются, никакой NFC/NFKC. После trim 1–120 Unicode code points (не bytes/UTF-16/graphemes). Ошибка поля title, никаких inserts. SQL constraints не заменяют валидацию.
- Границы: 120/121 ASCII и astral, пустая/whitespace, краевые NBSP/EM SPACE/CRLF, внутренние пробелы, FEFF, combining marks, NUL, malformed UTF-8/lone surrogate, null, number, boolean, array, object. XSS-like и SQL-like literal остаются текстом.
- created_at: timestamptz, UTC; wire ISO 8601 UTC, точность секунды. Restart сохраняет данные; intentional failure между двумя SQL операциями откатывает обе, без тестовых endpoint в обычном приложении.
- Ошибки: отсутствующий ресурс 404; invalid title штатная ошибка поля (redirect+session или 422); успешные мутации безопасный локальный redirect/navigation; CSRF отклонён до мутации; external redirect/host не принимается. Нет SQL/stack trace/credentials в HTTP; диагностируемая конфигурационная ошибка; XSS-safe serialization.
- A3: обязательный priority low/normal/high, normal для существующих, неверный/отсутствующий input отклоняется. A4: новый identifier + /work/{id}, прежний URL 404, исправить ссылки и redirect. A5: invalid field, missing record, intentional config failure, диагностика и repair. A3–A5 последовательны в одноразовых копиях A2; основной пример остаётся A2.
- Negative type gate: stale route identifier, missing/wrong required parameter, stale page contract; штатная генерация/typecheck, exit code до и после repair. FAIL статической гарантии не заменять runtime проверкой.

Машиночитаемые граничные примеры: `validation-cases.json`. Для invalid_encoding_cases передавать исходные байты либо JSON-текст без предварительной нормализации, не преобразовывать ошибку декодирования в допустимую строку. id_cases проверяют синтаксис и диапазон, существование записи проверяется отдельно.

## Измерение

A1 начинается с записанного clean starter (framework tracked M3, его историческое время не измеряем); setup включает dependency install, настройку, dev launch. A1 done: список/карточка и тест из одинакового демо; A2 начинается с сохранённого A1, done: весь CRUD/DB/security/typecheck/browser gate. Для framework перспективно выделять время прикладной адаптации от разработки DB module; пересечения отметить, не реконструировать время. Для каждого стека порядок A1,A2,A3,A4,A5; одинаковые проверки. Записать starter SHA/lock hash до операции, finish SHA/hash, точные версии и команды. Один оператор; агент не выдаёт субъективное DX за мнение пользователя. Измерять monotonic wall-clock, отдельно setup/feature/test и agent/tool/user pauses, framework-owned время вне app feature. Неизвестное = not measured, не 0.
