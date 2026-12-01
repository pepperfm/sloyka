# Рабочий API M1

[Назад к README](../README.md) · [Пример приложения](../examples/minimal-http/README.md)

Это описание фактического Core/HTTP/Routing API. Будущие возможности из [DX](../developer-experience.md) не считаются реализованными.

## Модули и декларации

`Sloyka\Core\Application::configure($projectPath)` создаёт builder. `with(Module ...$modules)` явно задаёт состав; порядок регистрации определяется зависимостями и порядком декларации. Модуль реализует `id(): string`, `dependencies(): array` (list of module ids) и `register(Registration $registration): void`. Core не является обязательным зарегистрированным модулем.

Registration принимает нативные PHP-DI definitions: `define($id, $definition, overridable: true)`. Повторная definition требует явного `override($id, $expectedOwner, $definition)` у модуля с зависимостью от текущего владельца. Пользовательский builder override тоже указывает текущего владельца. Структурные bindings HTTP/Routing не переопределяются; прикладные bindings могут использовать native factory/autowire/alias/decorate.

`declare(): Declarations` замораживает состав и создаёт snapshot без разрешения сервисов. `build(): Application` создаёт ленивый runtime graph. Повторный build того же builder возвращает то же Application; для новой операции создаётся новый builder. `Application::get()` предназначен для composition boundary, не для передачи контейнера бизнес-коду.

```php
use Sloyka\Core\Application;
use Sloyka\Http\HttpModule;
use Sloyka\Routing\RoutingModule;

$builder = Application::configure(__DIR__)
    ->with(
        new HttpModule(allowedHosts: ['localhost', '127.0.0.1']),
        new RoutingModule(routes: __DIR__ . '/routes.php'),
    );

$snapshot = $builder->declare();
$app = $builder->build();
```

Пример запуска использует `HttpEntrypoint::serve(static fn (): Application => require ...)` после подключения consumer autoload. SAPI создаёт Request из globals, строит свежий граф и отправляет Response один раз.

## Маршруты

Файл routes.php возвращает Closure(Router): void. Доступны get/post, обязательное уникальное имя, where(parameter, pattern) и middleware(...). GET имеет HEAD fallback; explicit HEAD, route groups и автоматическое discovery ещё не реализованы.

Handler — Closure либо [Controller::class, 'publicMethod']. Аргументы: Request, параметр текущего match, явно настроенный ValueResolverInterface, DI service, default (в таком порядке). Маршрутные параметры поддерживают string/int; преобразование int строгое, без переполнения. Union, intersection, variadic и mixed handler arguments не поддерживаются. Constructor injection использует обычный PHP-DI; его контракт не совпадает с ограничениями handler arguments.

`Sloyka\Routing\Url\UrlGenerator::generate($name, $parameters = [], $request = null, $referenceType = UrlReference::Path)` использует тот же registry, что и matcher. Абсолютный URL требует валидированный Request и `Sloyka\Routing\Url\UrlReference::AbsoluteUrl`. Constraints проверяются нативным matcher; пересечения разных маршрутов сохраняют порядок декларации.

## Middleware

Один pipeline для глобального списка `new HttpModule(middleware: [...])` и route middleware. Элемент — Closure(Request, Closure): Response или идентификатор DI-сервиса, реализующего Middleware (сервис может также возвращать Closure). Обработка: global middleware → matching → route middleware → native HttpKernel → reverse unwind → Response::prepare → send.

```php
use Closure;
use Sloyka\Http\Middleware\MiddlewareContract;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExampleHeader implements MiddlewareContract
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Example', 'yes');

        return $response;
    }
}
```

Можно вернуть Response без next; downstream middleware, контроллер и его аргументы тогда не разрешаются. Next действителен только синхронно внутри handle, принимает тот же Request и вызывается максимум один раз. Владелец ресурса освобождает его в finally. RequestStack активен внутри native kernel. Framework восстанавливает matched route metadata перед invocation; произвольные attributes не являются источником маршрута.

## Ответы, ошибки и границы

Обычный результат — Symfony Response или его поддерживаемый подтип (например JsonResponse). Неизвестный результат или ошибка приложения → 500 без raw message/trace. InputError → 400, matcher miss → 404/405 с Allow. Kernel error возвращается в route pipeline как Response; исключение middleware/cleanup выходит к outer boundary после unwind. HEAD готовится по исходному HTTP-методу; body пуст. Не отправляйте headers/body напрямую из приложения.

Allowed hosts задаются явно. Untrusted/malformed/missing Host и HTTP method override отклоняются. Trusted proxies, streamed/file responses, subrequests, persistent/parallel workers пока вне контракта. SAPI boundary не изолирует произвольный доверенный PHP. Нет встроенного логирования.

## Read-only диагностика

```php
$declarations = $app->declarations();
$modules = $declarations->modules;
$bindings = $declarations->bindings;
$routes = $declarations->metadataFor('routing', 'routes');
$middleware = $declarations->metadataFor('http', 'middleware');
```

Snapshot совпадает с результатом builder::declare. Modules содержат id/dependencies; bindings — id/owner/overrides, без definitions. Routes — name/method/path/handler/constraints/parameters/middleware order. Closures обозначены как closure, captures не сериализуются. Не помещайте секреты в явно передаваемые пользовательские metadata.

## Установка и проверка

[Рабочий пример](../examples/minimal-http/README.md) устанавливает реальные пакеты через Composer path repositories. Core-only fixture — tests/Fixtures/Distribution/core-only. Для независимых проверок используйте python3 tooling/verify-m1.py из корня. Версии пакетов зафиксированы; новый release или Composer update не входят в gate.

См. [архитектуру](../architecture.md), [ADR HTTP](adr/0002-http-lifecycle.md), [M1 evidence](../.ai-factory/plans/m1-core-http.md).
