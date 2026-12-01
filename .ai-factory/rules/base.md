# Базовые правила разработки

> Обязательные соглашения собственного PHP-кода (M4.2). Исторические frozen sources сохраняются без изменений.

## Форматирование PHP

- Глобальные PHP-классы, interfaces, traits и enums — через FQN (\LogicException, \Throwable, \Closure), без use для классов без namespace. Namespaced imports и use function DI\... сохраняются. Не добавлять FQN глобальным функциям/константам автоматически; aliased global imports исправлять при ревью.
- Обычные комментарии — /* ... */ (в том числе пояснения класса/метода без контракта). PHPDoc — только для типов, generics, array shapes, callable contracts, @throws, @internal, @deprecated и других значимых аннотаций/контрактов. Не удалять PHPDoc, используемый статическим анализом или runtime reflection. Особые tool directives и текст с */ не конвертировать механически.
- Сложные условия if/elseif: открывающая скобка после if, каждый логический операнд на отдельной строке, ||/&& перед операндом, закрывающая скобка отдельно. Дешёвые guards раньше regex/reflection/IO только при семантической эквивалентности (сохранить порядок побочных эффектов, short circuit и null/type guards). Выносить сложное условие в приватный predicate с понятным именем, если читабельнее.
- Конкатенация: ровно один пробел с обеих сторон точки.

Автоматические проверки: .php-cs-fixer.dist.php, PSR12 + concat_space + global_namespace_import(import_classes=false) + no_unused_imports + локальные Sloyka/block_comments и Sloyka/global_script_classes. Последнее правило охватывает unimported class references в global-namespace scripts; сложные alias/multiple namespaces и семантика условий проверяются ревью. Не подключать Pint и не переносить risky bundles. Formatter только dev dependency; исключены vendor/node_modules/build/cache/research и frozen examples/tasks. PHPDoc с аннотациями сохраняется; prose-only docblocks меняют reflection metadata, поэтому только собственный код и явно согласованный стиль.

## Имена и типы

- PSR-4; классы PascalCase, методы и переменные camelCase; не придумывать дополнительные соглашения без необходимости.
- Использовать нативные типы, readonly и enum там, где они выражают реальные гарантии.
- Не вводить динамические свойства, глобальные facades и непроверяемый any по умолчанию.
- Публичные контракты должны быть читаемы PHPStan и TypeScript.

## Структура

- Границы и направление зависимостей определены в корневом architecture.md.
- Добавлять файлы вместе с работающими сценариями, а не создавать заранее пустые слои.
- Не запрещать прямое использование API выбранных библиотек.
- Guard clauses и ранний return предпочтительны глубокой вложенности, когда это упрощает основной путь.

## Ошибки и диагностика

- Не подавлять исключения, не скрывать validation errors, не раскрывать stack trace и секреты в production.
- Не добавлять логирование в код фреймворка и технические пробы. Диагностика через исключения, возвращаемые результаты и инспекцию; вывод тестов и команд — evidence, не runtime logging. Не добавлять logger, Monolog, LOG_LEVEL.
- Строго различать raw input, валидацию, mapping, бизнес-операцию и сериализацию.

## Проверки

- Unit — для собственного кода; integration — с реальными компонентами; contract/browser — для PHP/Vue границы.
- Проверять отрицательные сценарии, изоляцию операций, корректность типов и безопасность.
- Не удалять или ослаблять тесты ради прохождения CI. Фиксировать команды, версии и exit codes.
- Не начинать следующую фазу при незакрытых блокерах её приёмки.

Обязательные ограничения: [RULES.md](../RULES.md).

PHP-CS-Fixer 3.95.32 пока не поддерживает PHP 8.6: запускать formatter на PHP 8.5 (например, на macOS `PATH=/opt/homebrew/opt/php@8.5/bin:$PATH composer style:check` / `composer style:fix` с тем же PATH). Не включать unsupported version bypass. Runtime/test PHP 8.6 остаётся без изменений.
