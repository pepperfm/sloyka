---
name: sloyka-routing
description: Declare Sloyka routes, named URLs, controller arguments and middleware. Use for endpoints, links and route constraints.
---

# Маршруты
routes/web.php возвращает closure с Sloyka\Routing\Router. Явно объявляй GET и POST, не предполагая других методов без проверки исходника. GET включает HEAD fallback. Каждому маршруту требуется уникальное имя:
    $router->get('/notes/{id}', [NoteController::class, 'show'])
        ->where('id', '[1-9][0-9]*')
        ->name('notes.show');
Контроллеры plain PHP; route arguments соответствуют именам и типам. Constructor DI. ->middleware(...) принимает class-string или closure. Не меняй registry после freeze().
Для серверных URL инъектируй Sloyka\Routing\Url\UrlGenerator и вызывай generate('notes.show', ['id' => $id]). По умолчанию путь. Для абсолютного URL нужен проверенный Request и UrlReference::AbsoluteUrl. Не строй URL из непроверенного Host. Не путай серверный генератор с TypeScript route().
Name/where не заменяют бизнес-валидацию и авторизацию.
