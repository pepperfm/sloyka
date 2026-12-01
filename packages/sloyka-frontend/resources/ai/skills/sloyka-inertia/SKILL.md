---
name: sloyka-inertia
description: Build Sloyka Inertia pages with Vue, Nuxt UI, page results and navigation. Use for controllers rendering pages or frontend navigation.
---

# Vue / Inertia
Это Vue + Inertia + Vite, не Nuxt runtime. Nuxt UI используется напрямую. Страницы в resources/js/Pages; регистрируй компонент явно в routes/pages.php (closure с PageRegistry), маршрут в routes/web.php.
В контроллере return page('Notes/Index', $props); либо Sloyka\Frontend\Page::render(). Результат PageResult; typed props реализуют PagePropsContract::toArray(). Для typed DTO укажи класс в PageRegistry::add('Notes/Index', NoteProps::class) и type-exports.php.
Проверяй helpers.php установленной версии. При наличии PageNavigation и PageFlash используй return to_route('notes.index')->flash('message', 'Saved.'); либо return page()->flash(['message' => 'Saved.'])->back('/notes'); возвращаемые типы соответствуют конкретному результату. Redirect flash требует SessionModule и SessionBoundary. Flash текущего ответа отдельно от props (usePage().flash).
Используй Inertia Link/useForm, серверную валидацию и настроенный CSRF. Для типизированного Vue defineProps<PageMap['Notes/Index']>() из generated/pages, route() из generated/routes. PHP — источник контрактов.
php bake dev запускает PHP и Vite; bun run typecheck/build для проверки. Не смешивай dev Vite origin и prebuilt assets.
