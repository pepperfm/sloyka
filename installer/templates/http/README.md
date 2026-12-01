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

## PHP coding conventions

Use fully qualified global classes (for example `\LogicException`, `\Throwable`, `\Closure`), ordinary block comments, PHPDoc for type/contract annotations, spaces around concatenation, and multiline complex conditions with cheap guards first where semantics permit. The framework repository uses PHP-CS-Fixer; no formatter is required at runtime in an installed project.
