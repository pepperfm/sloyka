---
name: sloyka-development
description: Develop Sloyka applications with explicit MVC, dependency injection and module composition. Use when writing application PHP.
---

# Разработка на Sloyka
Прочитай composer.json, bootstrap/app.php, routes/web.php и правила приложения. Sloyka — не Laravel: не придумывай Eloquent, facades, artisan, service providers и auto-routing.
PHP отвечает за HTTP, доступ, валидацию и бизнес-операции. App\ отображается на app/. Контроллеры в app/Http/Controllers, middleware в app/Http/Middleware, DTO в app/DTO. Models, Services и Repositories создавай только при необходимости; ORM отсутствует.
Constructor DI через PHP-DI, без service locator в бизнес-коде. bootstrap/app.php возвращает ApplicationBuilder: Application::configure($root)->with(...). build() создаёт runtime, declare() — метаданные.
Свой модуль реализует Sloyka\Core\Composition\ModuleContract: id(), dependencies(), register(Registration $registration). define() задаёт binding, override() требует expectedOwner. Не открывай БД при декларации.
public/index.php — единственная SAPI-точка отправки ответа; document root public/. Не копируй внутренности Bake в приложение.
PHP 8.6, strict_types, нативные типы, readonly где уместно, интерфейсы с Contract. Глобальные классы через FQN, namespaced classes импортируй. Обычные комментарии /* ... */, PHPDoc только для контрактов и всегда многострочный. Простая интерполяция вместо ненужной конкатенации; сложные выражения оставляй с точкой и пробелами. Дешёвые guards раньше дорогих при сохранении семантики.
Проверяй установленный API в vendor/pepperfm/sloyka-*/src. Pun format/lint и PHPStan запускай отдельно, если настроены. Не добавляй логгер во фреймворк.

## Трейты Core
Опциональные трейты Sloyka\Core\Traits: Dumpable (dump() возвращает объект, dd() завершает процесс с кодом 1), Makeable (make() передаёт позиционные и именованные аргументы конструктору, без DI), Conditionable (when()/unless() используют PHP truthiness, принимают callback и необязательный альтернативный callback; оба получают объект и значение, возвращаемое значение игнорируется). Не подключай трейты автоматически. Dumpable выводит результат __debugInfo() объекта, если метод существует; вложенные объекты и дополнительные аргументы могут содержать секреты. Не используй дампы как безопасный механизм редактирования данных или в production.
