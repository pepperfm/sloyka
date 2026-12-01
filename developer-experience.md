# Developer Experience — PHP-first Fullstack Framework

> M1: Core/HTTP API реализован. Vue, формы, БД и остальные возможности ниже — проектирование будущего API.

**Статус:** рабочий HTTP DX M1 и эскизы последующих этапов.

**Версия:** 0.4 (после реализации M1).

**Основание:** [framework-concept.md](framework-concept.md).

Раздел 2.1 описывает существующий API, проверенный в examples/minimal-http. Остальные примеры — кандидаты, если явно не указано иное; не обещают совместимости. Полный фактический контракт: [M1 runtime](docs/m1-runtime.md).

## 1. Как оценивать DX

- PHP остаётся источником серверных маршрутов, бизнес-логики и контрактов данных. TypeScript используется для frontend, а не для обязательного второго backend.
- Простая задача не требует церемоний сложного приложения. Сложная задача не вынуждает менять базовую модель разработки.
- Явность означает возможность проследить поведение, а не необходимость вручную вызывать каждый внутренний механизм.
- Не создавать Controller, Service, Repository, DTO и Interface для каждого endpoint только потому, что так принято.
- Удобные defaults допустимы, если их легко обнаружить, переопределить и проверить.
- Nuxt UI, Vue, сборка, маршруты и формы должны ощущаться как одна среда, если приложение использует frontend.
- Переиспользуем существующие протоколы и библиотеки, если они дают желаемый DX. Не проектируем универсальную обёртку над каждым пакетом.

Контрольный пример — менеджер задач: сначала страница без БД, затем CRUD, пользовательские задачи, очередь уведомлений. Во всех стадиях маршрутизация и способ возврата страницы остаются узнаваемыми.

## 2. Первое приложение

### 2.1. Минимальный HTTP-сервис (реализовано)

[Рабочий пример](examples/minimal-http/README.md) содержит bootstrap, routes, public/index.php, src и собственный Composer manifest/lock.

~~~php
// bootstrap.php
use Framework\Core\Application;
use Framework\Http\HttpModule;
use Framework\Routing\RoutingModule;

return Application::configure(__DIR__)
    ->with(
        new HttpModule(allowedHosts: ['localhost', '127.0.0.1', '[::1]']),
        new RoutingModule(routes: __DIR__ . '/routes.php'),
    )
    ->build();
~~~

~~~php
// routes.php
use Example\GreetingController;
use Example\ResponseHeader;
use Framework\Routing\Router;
use Symfony\Component\HttpFoundation\JsonResponse;

return static function (Router $router): void {
    $router->get('/health', static fn (): JsonResponse => new JsonResponse(['status' => 'ok']))
        ->name('health');

    $router->get('/hello/{name}', [GreetingController::class, 'show'])
        ->name('hello')
        ->middleware(ResponseHeader::class);
};
~~~

~~~php
// public/index.php
use Framework\Core\Application;
use Framework\Http\HttpEntrypoint;

require dirname(__DIR__) . '/vendor/autoload.php';

HttpEntrypoint::serve(static fn (): Application => require dirname(__DIR__) . '/bootstrap.php');
~~~

Request/Response — нативные Symfony HttpFoundation; lifecycle — HttpKernel, DI — PHP-DI. SAPI создаёт Request и отправляет Response один раз; bootstrap строит fresh graph. Декларации доступны через builder::declare() или Application::declarations(), без выполнения handler. Application::get() разрешает entrypoint на composition boundary, не в бизнес-коде. Core-only устанавливается без HTTP/Routing; JSON-пример не требует JS. Проверка: python3 tooling/verify-m1.py. PHP ^8.5; испытан 8.5.13 CLI/cli-server.

### 2.2. Первая Vue-страница

Добавляем VueModule, Vite, Vue и Nuxt UI. Приложение получает обычную веб-страницу, не обязано создавать отдельный JSON endpoint для её данных.

~~~php
$router->get('/', static fn () => Page::render('Home', [
    'title' => 'Мои задачи',
]))->name('home');
~~~

~~~vue
<!-- resources/pages/Home.vue -->
<script setup lang="ts">
defineProps<{ title: string }>()
</script>

<template>
  <UContainer>
    <h1>{{ title }}</h1>
    <UButton label="Начать" />
  </UContainer>
</template>
~~~

Здесь тип описан вручную только для иллюстрации переходного состояния. Целевой DX — вывод типов из явного PHP-контракта (см. раздел 5), без обязательного DTO для тривиальной страницы.

Page::render возвращает самостоятельный PageResult — описание ответа, а не глобальный сервис, который ищет текущий Request. Конвертация описания в HTML или ответ навигации происходит в HTTP-интеграции.

Стартовый шаблон подключает Vue/Nuxt UI и их необходимые стили, создаёт entrypoint и конфигурацию сборки. Разработчик может открыть и изменить эти файлы. Автоимпорты компонентов и composables допустимы, если IDE и статический анализ видят те же имена.

### 2.3. Прикладной DX M4.2 (реализованный контракт)

[ADR 0008](docs/adr/0008-application-architecture.md): отдельные app/ и resources/, App\\Http\\Controllers, необязательные Models/Services/Repositories/DTO. bootstrap/app.php — явная композиция, routes/web.php — PHP authority; Vue literal page через InertiaRenderer, typed page через PageProps и opt-in ExportSelection. Цель: чистая Welcome без Tasks, пользователь добавляет реальные слои командами bake make:*. Реализовано в новых installer templates и Bake. См. [структуру приложения](docs/application-architecture.md) и [developer handbook](docs/developer-guide.md). Финальная strict-приёмка 14/14 PASS (01.12.2026); [evidence M4.2](.ai-factory/plans/m4-2-application-architecture-dx.md). Это подтверждение воспроизводимого workflow, не доказательство превосходства над Laravel.

## 3. Маршруты, контроллеры и middleware

В M1 — явное объявление get/post, name, where, middleware. Следующий пример с group() и CurrentUser — будущий DX, этих API пока нет; PageResult реализован в M2. Предварительный default — явное объявление в PHP. Атрибуты допустимы как альтернативный способ регистрации, но не второй независимый источник маршрутов.

~~~php
return static function (Router $router): void {
    $router->group('/tasks', middleware: [Authenticated::class],
        routes: static function (Router $router): void {
            $router->get('/', [TaskController::class, 'index'])
                ->name('tasks.index');
            $router->post('/', [TaskController::class, 'store'])
                ->name('tasks.store');
            $router->get('/{id}', [TaskController::class, 'show'])
                ->where('id', '[0-9]+')
                ->name('tasks.show');
        },
    );
};
~~~

~~~php
final readonly class TaskController
{
    public function __construct(
        private TaskQueries $tasks,
        private TaskActions $actions,
        private UrlGenerator $urls,
    ) {}

    public function show(int $id, CurrentUser $user): Response|PageResult
    {
        $task = $this->tasks->findOwned($user->id, $id);

        if ($task === null) {
            return new Response('', 404);
        }

        return Page::render('Tasks/Show', new TaskShowProps($task));
    }
}
~~~

Автоматическое внедрение зависимостей по типу допустимо. Значения маршрута преобразуются строго по объявленному типу; невалидный или выходящий за диапазон id не превращается молча в 0. В M1 несоответствие constraint → 404, ошибка преобразования совпавшего параметра → 400.

Зависимости конструктора разрешаются контейнером, а CurrentUser — явно настроенным resolver из контекста запроса. Для начала не нужен неявный route model binding: загрузку ресурса видно в контроллере. Опциональный binding возможен, если его диагностика, авторизация и обработка ошибок достаточно прозрачны.

В M1 таблица доступна через Application::declarations()->metadataFor('routing', 'routes'); CLI — будущая интеграция: имя, HTTP-метод, URI, handler, middleware, параметры. Дубли имён и неоднозначные конфликты должны выявляться до обработки запроса; законные пересечения требуют определённого правила приоритета. Генерация URL использует ту же таблицу.

## 4. Прогрессивное подключение возможностей

~~~php
// bootstrap.php после расширения приложения
return Application::configure(__DIR__)
    ->with(
        new HttpModule(),
        new RoutingModule(routes: __DIR__.'/routes.php'),
        new VueModule(),
        new DatabaseModule(),
        new SessionModule(),
        new AuthModule(),
        new ValidationModule(),
    )
    ->build();
~~~

Модули регистрируются явно, но не требуют ручного связывания десятков внутренних сервисов. Зависимости модулей проверяются при сборке приложения: например, если AuthModule использует сессии, отсутствие SessionModule приводит к понятной диагностике. Автоматическое подключение модулей не является default; внутренние сервисы самого подключённого модуля регистрируются автоматически.

Отдельно различаем установку Composer-пакета, подключение модуля и включение конкретной возможности конфигурацией. Отключение модуля не гарантирует удаление транзитивных зависимостей.

Состав модулей не определяет архитектуру прикладного кода. Можно использовать одну closure, один контроллер, набор функций либо классы предметной области. Не вводим обязательные репозитории и сервисы; в примерах они нужны только для демонстрации разделения задач.

Конфигурация читается в одной точке сборки; секреты поступают из окружения и не экспортируются во frontend. Модуль проверяет обязательные параметры до запуска. В обычном прикладном коде предпочтительнее типизированная конфигурация через DI, а не произвольное чтение переменных окружения.

## 5. PHP и Vue: типизация и маршруты

### 5.1. Данные страницы

Для нетривиальной страницы предлагаем явный экспортируемый PHP-контракт:

~~~php
final readonly class TaskData
{
    public function __construct(
        public int $id,
        public string $title,
        public bool $completed,
    ) {}
}

final readonly class TaskShowProps
{
    public function __construct(public TaskData $task) {}
}

final readonly class TaskIndexProps
{
    /** @param list<TaskData> $tasks */
    public function __construct(public array $tasks) {}
}
~~~

~~~php
// TaskController::index()
public function index(CurrentUser $user): PageResult
{
    return Page::render(
        'Tasks/Index',
        new TaskIndexProps($this->tasks->forUser($user->id)),
    );
}
~~~

Желаемый результат генерации:

~~~ts
// generated/contracts.ts
export interface TaskData {
  id: number
  title: string
  completed: boolean
}

export interface TaskIndexProps {
  tasks: TaskData[]
}
~~~

~~~vue
<script setup lang="ts">
import type { TaskIndexProps } from '@/generated/contracts'
import { route } from '@/generated/routes'

defineProps<TaskIndexProps>()
</script>

<template>
  <UContainer>
    <UCard v-for="task in tasks" :key="task.id">
      <ULink :to="route('tasks.show', { id: task.id })">
        {{ task.title }}
      </ULink>
    </UCard>
  </UContainer>
</template>
~~~

Навигационный компонент должен использовать frontend-протокол, а не делать полную загрузку страницы при каждом переходе. В примере ULink условно интегрирован с таким адаптером; если это не поддерживается выбранной библиотекой, применяем явно импортируемый PageLink. Не предполагаем наличие Vue Router для серверных маршрутов.

Одна таблица маршрутов генерирует PHP URL builder и TS-клиент. Клиент проверяет обязательные параметры; сервер проверяет их заново. Данные пользователя, host и query сериализуются безопасно. Сгенерированный URL ничего не говорит о наличии прав на ресурс.

Ключевой вопрос: как надёжно сопоставить Page::render('Tasks/Index', ...) с типом props. Генератор не должен угадывать динамические строки. Кандидаты: явный реестр экспортируемых контрактов, статически анализируемые вызовы, атрибуты или типизированный descriptor страницы. Для сложных страниц нужен один однозначный контракт. Для простых литеральных props исследуем безопасный вывод либо небольшое явное объявление.

Правила экспорта: только предназначенные клиенту поля; нельзя сериализовать целую ORM-модель или произвольный объект по умолчанию. Nullable и optional не одно и то же. Для списков нужны типы элементов, для enum — правило сериализации, для дат — формат, для больших int и decimal — отдельная политика без потери точности JavaScript. Неизвестный тип приводит к диагностике, а не молчаливому any.

### 5.2. Как это работает для разработчика

- Изменил PHP-контракт — генератор обновил TS-типы в dev-режиме.
- Ошибка в имени маршрута или параметрах обнаруживается при typecheck.
- CI проверяет, что генерация воспроизводима; выбираем либо хранение generated-файлов в Git с проверкой diff, либо обязательную генерацию перед сборкой.
- PHPStan и TS проверяют разные стороны границы; интеграционные тесты проверяют соответствие фактической сериализации контракту.

Не обещаем полную сквозную типизацию произвольного PHP. Явные DTO и декларации — допустимая цена надёжности. Не заставляем создавать DTO для каждого простого JSON-ответа.

## 6. Формы и валидация

Различаем form state (промежуточные значения), wire input (фактический payload до проверки) и validated DTO (строгие типы после mapping). В первом сценарии title — строка во всех трёх представлениях, но пустая строка невалидна. Для чисел, enum, null и отсутствующих ключей задаём явное правило преобразования; не генерируем тип формы из DTO автоматически при различии wire-контракта. Входной контракт отдельный от page props и моделей БД. Предлагаемый синтаксис правил условный:

~~~php
final readonly class CreateTaskInput
{
    public function __construct(
        public string $title,
    ) {}

    public static function rules(): array
    {
        return [
            'title' => Rules::string()->required()->max(200),
        ];
    }
}
~~~

~~~php
// TaskController::store()
public function store(
    Request $request,
    InputValidator $validator,
    CurrentUser $user,
): Response {
    $input = $validator->validate(
        $request,
        CreateTaskInput::class,
    );

    $this->actions->create($user->id, $input);

    return new RedirectResponse($this->urls->generate('tasks.index'), 303);
}
~~~

validate() выполняет проверку и строгое преобразование в DTO. Входные данные не передаются в ORM массовым присвоением. Неизвестные поля либо отвергаются, либо игнорируются по явной политике; поля, нужные протоколу (например, CSRF), обрабатываются отдельно. Ошибки преобразования не становятся необработанными TypeError.

Для CreateTaskWire источник — явная декларация wire-контракта; в этом простом случае она может ссылаться на те же строковые поля CreateTaskInput, без второго DTO. Если типы различаются, декларация задаёт отдельный wire-тип и mapping. TypeScript-имя CreateTaskWire генерируется, а не объявляется вручную в Vue.

Альтернативный DX — типизированный CreateTaskInput в аргументе контроллера с явно зарегистрированным resolver. Сравнить с явным вызовом validate(): экономия повторений против скрытого поведения и диагностики. Не выбирать оба механизма как обязательные.

~~~vue
<script setup lang="ts">
import { useForm } from '@/frontend'
import { route } from '@/generated/routes'
import type { CreateTaskWire } from '@/generated/contracts'

// Здесь form state и wire input совпадают по форме.
const form = useForm<CreateTaskWire>({ title: '' })

function submit() {
  form.post(route('tasks.store'))
}
</script>

<template>
  <UForm :state="form" @submit="submit">
    <UFormField name="title" label="Название" :error="form.errors.title">
      <UInput v-model="form.title" />
    </UFormField>
    <UButton type="submit" :loading="form.processing">
      Добавить
    </UButton>
  </UForm>
</template>
~~~

useForm — условный интерфейс клиентского адаптера; предпочтительно переиспользовать существующий, если его контракт подходит. Серверные ошибки отображаются у конкретного поля, введённое значение сохраняется. Клиентская проверка может улучшать UX, но не заменяет серверную.

Для этапа 2 используем локальный session-backed demo store (только в example, не в Core). POST сохраняет задачу в сессии до отправки 303; следующий GET читает ту же сессию. При ошибке POST сохраняет одноразовый error bag, следующий целевой GET забирает его в page props и удаляет из сессии. Ввод сохраняет upstream useForm. Back/forward может восстановить исторический snapshot; новый GET не должен заново выдавать очищенный error bag. Cookie-session требует CSRF и изоляции даже без логина; токен выдаётся через выбранный проверенный механизм и отправляется клиентом на каждую мутацию, не попадая в общий лог или публичный кеш. При смене/истечении сессии demo-данные недоступны; отдельный клиент их не видит. Для независимого JSON API — 422, не session redirect. На этапе 4 demo store заменяется PostgreSQL в примере, не универсальным repository API.

## 7. База данных и бизнес-операции

Не навязываем собственный ORM и не пытаемся спрятать все SQL-библиотеки за одним интерфейсом. Пример ниже использует Doctrine DBAL только как кандидата для исследования; выбор не принят.

~~~php
use Doctrine\DBAL\Connection;

final readonly class TaskQueries
{
    public function __construct(private Connection $db) {}

    /** @return list<TaskData> */
    public function forUser(int $userId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, title, completed FROM tasks
             WHERE user_id = ? ORDER BY id DESC',
            [$userId],
        );

        return array_map(TaskDataMapper::fromRow(...), $rows);
    }
}
~~~

TaskDataMapper явно преобразует типы, возвращаемые драйвером, в контракт TaskData. Особенно важны bool, nullable, decimal и идентификаторы; нельзя полагаться на случайное приведение строк к bool. В реальной реализации проверяем типы драйвера и границы значений.

Если приложение выбирает ORM, оно может непосредственно пользоваться его сущностями, Query Builder и транзакциями. Не заставляем переписывать выражения SQL или CRUD в наш DSL. Для простых случаев допускается запрос к БД прямо из обработчика, если его легко читать и тестировать.

~~~php
final readonly class TaskActions
{
    public function __construct(private Connection $db) {}

    public function create(int $userId, CreateTaskInput $input): void
    {
        $this->db->insert('tasks', [
            'user_id' => $userId,
            'title' => $input->title,
            'completed' => false,
        ]);
    }

    public function complete(int $userId, int $taskId): bool
    {
        $affected = $this->db->executeStatement(
            'UPDATE tasks SET completed = TRUE
             WHERE id = ? AND user_id = ?',
            [$taskId, $userId],
        );

        return $affected > 0;
    }
}
~~~

Если операция состоит из нескольких записей, граница транзакции видна в прикладном коде: Connection::transactional(...) или эквивалент выбранной библиотеки. Отправка внешнего HTTP-запроса, почты или задания не должна происходить внутри транзакции без осознанного решения.

Миграции и тестовые данные — возможности модуля БД, а не функции ядра. Сначала исследуем готовые инструменты миграций и их интеграцию в общий CLI.

## 8. Авторизация и доступ

AuthModule предоставляет механизм аутентификации, SessionModule — хранение состояния сессии. Аутентификация не заменяет авторизацию. В примерах чтение задач ограничено владельцем, а изменение содержит owner constraint в SQL.

Для более сложных правил предлагаем явную проверку через обычный класс политики:

~~~php
public function update(
    int $id,
    CurrentUser $user,
    Request $request,
    InputValidator $validator,
): Response {
    $task = $this->tasks->find($id);

    if ($task === null) {
        return new Response('', 404);
    }

    $this->policy->assertCanUpdate($user, $task);

    $input = $validator->validate($request, UpdateTaskInput::class);
    $this->actions->update($user->id, $id, $input);

    return new RedirectResponse($this->urls->generate('tasks.show', ['id' => $id]), 303);
}
~~~

Это альтернативное расширение контроллера: зависимости policy, DTO, метод update и маршрут должны быть явно добавлены. В примере политика разрешает изменение владельцу; запись повторно проверяет ownership, чтобы не создавать TOCTOU-уязвимость. Для других моделей доступа нужна соответствующая атомарная гарантия.

Политика — не обязательная иерархия базовых классов. Можно использовать middleware, доменные проверки или обычные функции. Фреймворк унифицирует отображение отказов в 401/403/404 и редиректы для веб-интерфейса, но выбор семантики конкретного ресурса принадлежит приложению.

Сессии, CSRF, cookie flags, session regeneration после входа, rate limiting, trusted proxies, безопасные redirects, хеширование паролей и защита от утечки props должны быть частью осознанной конфигурации веб-приложения. Для production небезопасные defaults недопустимы. Не реализовывать криптографию самостоятельно.

## 9. Консоль, очереди и рост приложения

ConsoleModule добавляется без HTTP. QueueModule подключается отдельно и предоставляет контракт отправки заданий и регистрацию обработчиков.

~~~php
final readonly class NotifyTaskCreated
{
    public function __construct(public int $taskId) {}
}

final readonly class NotifyTaskCreatedHandler
{
    public function __construct(private TaskNotifier $notifier) {}

    public function __invoke(NotifyTaskCreated $job): void
    {
        $this->notifier->sendForTask($job->taskId);
    }
}
~~~

~~~php
// Конфигурация обработчиков, условный API.
$queue->handle(NotifyTaskCreated::class, NotifyTaskCreatedHandler::class);

// После успешного commit, если бизнес-сценарий требует уведомления.
$queue->dispatch(new NotifyTaskCreated($taskId));
~~~

Передаём сериализуемые данные, а не живой ORM-объект или сервис из контейнера. Очередь может выполнять задание повторно: обработчик обязан учитывать идемпотентность, retry и отказ. Dispatch после commit исключает обработку ещё не зафиксированной записи, но не гарантирует доставку при сбое между commit и enqueue; для критичных событий исследуем transactional outbox.

Предлагаемая команда:

~~~php
final readonly class PruneTasks
{
    public function __construct(private TaskMaintenance $tasks) {}

    public function __invoke(): int
    {
        $this->tasks->pruneCompleted();

        return 0;
    }
}
~~~

~~~php
$console->command('tasks:prune', PruneTasks::class);
~~~

Регистрация видима, DI работает одинаково в HTTP, CLI и обработчиках. Scheduler может ссылаться на такую команду, но не обязан существовать для её запуска.

Scope запроса/задачи сбрасывается между обработками. Worker не наследует пользователя и request context предыдущего задания. Для прототипа обычный PHP HTTP runtime допустим; поддержка long-running runtimes требует отдельных тестов изоляции.

## 10. Инструментарий и SSR

Предварительный DX CLI (имя исполняемого файла условное):

~~~sh
php bin/app dev
php bin/app routes:list
php bin/app modules:list
php bin/app container:inspect
php bin/app types:generate
php bin/app test
php bin/app build
php bin/app queue:work
~~~

На этапе 3 генерация доступна через php bin/types-generate; её сервис не зависит от Console. На этапе 6 Symfony Console регистрирует types:generate как вызов того же сервиса, без второй реализации. Команды выше — целевой DX.

Не нужно заново реализовывать Vite, Composer, PHPUnit, PHPStan и управление процессами. CLI может делегировать им работу и возвращать исходные exit codes. Вызов отдельных инструментов должен по-прежнему работать. Dev-команда запускает только выбранные компоненты и корректно завершает дочерние процессы; в production запускаются готовые процессы, а не dev supervisor.

SSR подключается отдельно: PHP определяет страницу и props, JS-renderer генерирует HTML, клиент гидратирует его. Не переносим серверную бизнес-логику в JS ради SSR. При выключении SSR контроллеры и формы не меняются. Нужно выбрать политику fallback, ограничений времени и передачи ошибок; секреты и cookies не передаются renderer без необходимости. Режим разработки и production используют одинаковый page contract.

Frontend-навигация, back/forward, redirects, validation errors, сохранение scroll/state, partial reloads и asset version mismatch — не косметические детали. Сначала исследуем Inertia-клиент и протокол; свой клиент оправдан только при доказанном ограничении. Не обещаем, что Nuxt UI, Vite и выбранный адаптер уже совместимы: это задача следующего этапа.

## 11. Тестирование и диагностика

Пример желаемого HTTP-теста (синтаксис условный, не требует собственного тестового фреймворка):

~~~php
public function test_user_can_create_task(): void
{
    $user = $this->fixtures->user();
    $client = $this->app->testClient()->actingAs($user);

    $client->postRoute('tasks.store', data: [
        'title' => 'Проверить DX',
    ])->assertRedirectToRoute('tasks.index');

    $client->getRoute('tasks.index')
        ->assertPage('Tasks/Index')
        ->assertProp('tasks.0.title', 'Проверить DX');
}
~~~

Нужны unit-тесты без HTTP и контейнера, HTTP integration tests через фактический pipeline, тесты сериализации и контракта, а также минимальный браузерный сценарий с Vue. Test client, если его создаём, не должен обходить middleware незаметно. actingAs — явная тестовая возможность, а проверка реального входа, cookies и CSRF выполняется отдельно. Тестовые транзакции и fixtures зависят от выбранного модуля БД.

Обязательные отрицательные сценарии: пустая форма, неверный тип id, отсутствие записи, попытка доступа другого пользователя, запрос без CSRF, несовпадение TS-контракта с ответом, повторное выполнение задания, ошибка конфигурации модуля. При отключении frontend JSON-сервис остаётся работоспособным без JS.

Диагностика отвечает на вопросы: почему выбран маршрут, какой middleware сработал, откуда взялся сервис, почему модуль не загружен, почему не сгенерирован тип. В dev доступны подробности; production не раскрывает секреты, аргументы запросов и stack trace клиенту.

## 12. Сравнение DX: критерии, а не обещания

Сравниваем два эквивалентных профиля. Профиль A (Milestone A): локальный однопользовательский список, карточка, создание с ошибками, завершение, PostgreSQL, типизированные маршруты/данные и минимальная защита форм; без полноценного auth и очередей во всех трёх вариантах. Профиль B: тот же сценарий плюс auth, ownership и фоновая операция после реализации соответствующих возможностей. Для Nuxt используем Nitro, для Laravel — Laravel + Inertia + Nuxt UI. В каждом профиле одинаковые требования к безопасности, типизации и тестам; контрольные стеки используют актуальные штатные генераторы и helpers. Профиль A не доказывает пригодность для сложных многопользовательских систем.

| Область | Laravel + Inertia | Nuxt | Целевой DX |
| --- | --- | --- | --- |
| Серверная логика | PHP | Обычно TS/JS | PHP |
| Маршруты страниц | PHP | Обычно файловые Vue-маршруты | PHP |
| Контракт страницы | Inertia props, возможна генерация типов | Данные страницы и типы TS | Единый PHP-контракт и генерация TS |
| Форма | Inertia и серверная валидация | Клиентская отправка и серверная проверка | Не хуже существующих удобных средств |
| Рост backend | Развитые встроенные возможности | Подбор интеграций | Явное расширение возможностями |
| Состав приложения | Конфигурация и пакеты Laravel | Nuxt и модули | Собственная композиция |
| Сопровождение | Зрелый upstream | Зрелый upstream | Наши интеграции и upstream компонентов |

Это качественное сравнение моделей разработки, не результат бенчмарка. Современные Laravel и Nuxt могут закрывать часть требований готовыми средствами; новый фреймворк обязан показать дополнительную пользу, а не просто другое название классов.

Канонический [Evaluation protocol](research/spikes.md#evaluation-protocol--m4-и-профиль-b) зафиксирован в M0 до контрольных приложений; краткое описание:

- Создать три эквивалентных минимальных проекта из документированных стартовых точек.
- Посчитать обязательные ручные объявления и места дублирования контракта; отдельно учитывать прикладной и инфраструктурный код, не считать generated-код ручным.
- До реализации зафиксировать одинаковые исходные условия и операции: первый запуск, добавление обязательного поля, переименование маршрута, диагностика ошибки и подключение БД; фоновая операция только в профиле B. Фиксировать команды, время, изменённые ручные файлы и контракты.
- Проверить, насколько легко найти источник ошибки, неправильную регистрацию сервиса и неожиданный побочный эффект.
- Проверить, сколько собственного интеграционного кода и каких security-sensitive механизмов требуется сопровождать.
- Сначала проверить одинаковые функциональные/security gates; при невыполнении сравнение недействительно. Затем отдельно оценить ручные повторы, число затронутых контрактов, диагностику и объём собственных security-sensitive интеграций. Решение go/no-go обосновать данными и компромиссами, без произвольного процента выигрыша. Остановка или сужение проекта допустимы.

## 13. Решения, которые предстоит принять

| Вопрос | Предварительная гипотеза | Что исследовать |
| --- | --- | --- |
| HTTP | HttpFoundation + HttpKernel (ADR 0002) | M1: вокруг Response, middleware contract и безопасные ошибки |
| Routing | Symfony Routing, один PHP-реестр | M1: get/post, параметры, metadata реализованы; группы позже |
| DI | PHP-DI (ADR 0001), явные модули | M1: provenance, overrides, freeze реализованы; boot performance не измерялась |
| Page protocol | Inertia 3 (ADR 0004) | M2 renderer, Vue forms/history; SSR позже |
| Контракты | Явные DTO для сложных страниц | Сопоставление страницы и типа, экспорт и сериализация |
| Validation | Symfony Validator в Tasks example | M2 strict raw input → DTO; общий ValidationModule позже |
| Database | Без обязательного ORM | DBAL, ORM, миграции, транзакции, драйверы |
| Auth | Явные проверки и готовые механизмы | M2 Session/CSRF; auth/политики позже |
| CLI | Общий вход, делегирование | Console и управление dev-процессами |
| Distribution | Один репозиторий для прототипа | Границы пакетов и модулей после проверки |

Название, лицензия, публичная стабильность API и структура пакетов пока открыты. Базовые версии подтверждены ADR 0001–0003; остальные зависимости остаются кандидатами (latest compatible stable при проверке).

## 14. Контрольная точка перед архитектурой

Для первого сквозного прототипа достаточно HTTP, routing, DI, Vue-страницы, навигации, формы, серверной валидации и одного генерируемого контракта. Простое сохранение данных можно включить, если оно необходимо для честной проверки формы. Авторизацию, SSR, очередь и long-running runtime оцениваем отдельно; это требования к расширяемости и будущей реализации, а не обязательный объём первого прототипа.

Исследование и архитектурные решения зафиксированы в components-research.md, architecture.md, ADR и implementation-plan.md. M0 gate пройден; M1 закрыт, работающий API подтверждён clean gate, финальные review и strict verify PASS. Не выбирать остальные библиотеки по одному красивому примеру.

Важный критерий: разработчик должен чаще читать код приложения, чем разбираться с тем, как устроен сам фреймворк.

Рабочий M2 DX: PHP page/route registry, явные props и action/href, upstream useForm + Nuxt UI, dev/HMR и prebuilt build. Не требуется второй router или Nuxt server. [API/запуск](docs/m2-runtime.md), [пример](examples/tasks/README.md). M3: реальный Tasks UI использует generated PageMap, CreateTaskWire и route() вместо ручных TS declarations и URL props. Команды, ограниченный профиль и strict gate: [docs/m3-types.md](docs/m3-types.md).

### Evidence границы M3 / M4

Change-driven tests доказывают, что после regeneration добавленное обязательное поле ломает form initializer, rename — route caller, изменение scalar — аргумент route(), удаление поля — Vue template. Мутации ID и completed изолируют compile-time проверку: не доказывают полную работоспособность изменённого PHP приложения. Не считать repair TS-потребителя завершённой бизнес-фичей при будущем сравнении M4. Nullable/optional отвергаются до записи, serializer-only drift выявляется actual JSON/TS fixture. Manual и generated files учитываются отдельно; no framework logging. M4 проверяет эти гарантии на полном изменении приложения.

### Реализованный M4 DX

PHP сохраняет контроль над HTTP/DI, native DBAL используется без обязательных Model/Repository. Config читается лениво, миграции отдельно под owner role, типы генерируются без подключения к БД. В A3 framework обнаружил server→page drift и missing form initializer; A4 обнаружил stale route и missing parameter. Laravel + Inertia/Wayfinder в проверенной конфигурации не поймал page scalar drift и missing route parameter статикой; оба выявлены runtime. Nuxt/Nitro поймал все эти негативные сценарии штатными TS tools, но для реального HTTP 404 старой SPA страницы нужен дополнительный middleware. Manual route string в framework TaskPageRenderer также был пойман браузером, не typecheck.

Файлы, декларации, exact diagnostics, ограничения и текущий вывод: [evaluation](research/evaluation.md). Нет доказательства выигрыша по времени разработки: replay timings включают install/build/test, интервалы A1/A2 пересекались, активное время и pauses не измерены. Предварительная рекомендация narrow; личный DX оценивается пользователем через [walkthrough](research/profile-a/walkthrough.md), решение Milestone A отдельное.

Техническая приёмка M4: два независимых strict M4 PASS 30.11.2026. Субъективный DX не измерялся; Milestone A: NARROW, пользователь намерен попробовать фреймворк в новом локальном приложении.
