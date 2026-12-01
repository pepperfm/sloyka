# Sloyka Console (Bake)

Optional application CLI, PHP ^8.6 and Symfony Console. Include the package in the application require section, not require-dev. Core has no dependency on Console.

The generated root entrypoint registers HTTP or Vue commands. Use php bake list, php bake serve or php bake dev. Servers bind only to loopback; the Vue dev command supervises PHP and Vite via Bun. Production migration commands require an explicitly configured database owner environment.
