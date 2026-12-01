# Sloyka HTTP starter

PHP ^8.6, Composer. No database or JavaScript runtime.

```bash
composer install
php bake serve
```

Open http://127.0.0.1:8000/ (JSON). Edit routes/web.php and app/Http/Controllers/HomeController.php. The composition root is bootstrap/app.php. The PHP development server is loopback-only, not production deployment.

Sloyka is experimental. Without a Composer lock the first dependency resolution creates one; commit the resulting application lock only when it contains portable distribution URLs.

## Generate application classes

    php bake make:controller Admin/UserController
    php bake make:middleware Authenticate
    php bake make:model User
    php bake make:service InvoiceService
    php bake make:repository UserRepository
    php bake make:dto UserData

Generators use the complete PascalCase class name (no automatic suffix), create optional directories on demand, require ext-posix and an owner-controlled project, and never overwrite existing files. They do not register routes, ORM models or dependency bindings.

## Local exception diagnostics

    php bake serve --debug

Diagnostics are opt-in. A valid SLOYKA_APP_DEBUG=1 also enables them for the local PHP CLI server; --debug overrides 0, and invalid values are rejected. Only the PHP child receives debug in Bake dev. Built assets, type generation and Vite origin do not enable it. Do not expose debug servers via a public listener, reverse proxy or tunnel. Other SAPIs (including FPM), non-loopback transport and requests with proxy headers remain opaque even when configured on.

HTTP 500 errors render bounded HTML with the exception class, allowed project-relative PHP file/line and up to 12 trace locations. Arbitrary exception messages, previous exceptions, arguments, source lines, request data, SQL/credentials and external paths are omitted. HEAD has no body; an Inertia request gets a normal non-Inertia error response. There is no integrated logging. Failures before trusted config, or in the renderer itself, return the neutral 500. HTTP 400/404/405 and normal responses are unchanged.

## PHP coding conventions

Use fully qualified global classes (for example `\LogicException`, `\Throwable`, `\Closure`), ordinary block comments, PHPDoc for type/contract annotations, spaces around concatenation, and multiline complex conditions with cheap guards first where semantics permit. The framework repository uses PHP-CS-Fixer; no formatter is required at runtime in an installed project.
