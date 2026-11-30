# Sloyka HTTP starter

PHP ^8.5, Composer. No database or JavaScript runtime.

\`\`\`bash
composer install
php -S 127.0.0.1:8000 -t public router.php
\`\`\`

Open http://127.0.0.1:8000/ (JSON), /health or /hello/world. Edit routes.php and src/. The PHP development server is loopback-only, not production deployment.

Sloyka is experimental. The public package release is pending; local registry installations are test-only. Without a Composer lock the first dependency resolution creates one; commit the resulting application lock only when it contains portable distribution URLs.
