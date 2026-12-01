---
name: sloyka-contracts
description: Export explicit DTOs, named routes and Inertia page props to TypeScript. Use when modifying frontend contracts.
---

# PHP → TypeScript
PHP — источник истины. Используй readonly DTO с нативными типами и значимым PHPDoc для list/array shapes. Typed page DTO реализует Sloyka\Frontend\PagePropsContract и toArray(): array; возвращаемые значения соответствуют сериализуемым полям.
В routes/pages.php зарегистрируй компонент и класс DTO. В type-exports.php явно выбери экспорт:
    return new \Sloyka\Types\ExportSelection(
        types: [['class' => NoteProps::class, 'name' => 'NoteProps']],
        routes: ['notes.index', 'notes.show'],
        pages: [['component' => 'Notes/Index', 'csrf' => false]],
    );
Используй импорт NoteProps в реальном файле и сверяй supported wire types по установленным DtoTransformer и ExplicitProvider. Не экспортируй служебные errors/csrf как произвольные props; не добавляй неподдерживаемые transformer attributes.
    php bake types:generate
    php bake types:generate --check
    bun run typecheck
    bun run build
resources/js/generated/{contracts,pages,routes}.ts — генерируемые артефакты, не редактировать вручную. Vue использует PageMap и route() с типами параметров; сервер по-прежнему проверяет ввод и права.
