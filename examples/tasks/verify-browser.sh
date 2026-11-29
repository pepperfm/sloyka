#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
source_dir="$PWD"
work="$(mktemp -d "${TMPDIR:-/tmp}/framework-m2.XXXXXXXX")"
trap 'rm -rf "$work"' EXIT
export PLAYWRIGHT_BROWSERS_PATH="${PLAYWRIGHT_BROWSERS_PATH:-$source_dir/.cache/playwright}"
mkdir -p "$work/examples/tasks" "$work/packages"
for package in core http routing frontend session; do
  cp -R "../../packages/$package" "$work/packages/"
done
cp -R composer.json composer.lock bootstrap.php routes.php pages.php router.php src package.json bun.lock tsconfig.json vite.config.ts playwright.config.ts tests "$work/examples/tasks/"
cd "$work/examples/tasks"
mkdir public
cp "$source_dir/public/index.php" public/
mkdir -m 700 "$work/sessions"
touch "$work/.m2-disposable"
export TASKS_SESSION_DIR="$work/sessions"
export M2_DISPOSABLE=1
before="$(shasum -a 256 composer.lock bun.lock)"
composer install --no-dev --no-interaction --prefer-dist
bun install --frozen-lockfile
bun run build
# PHP entrypoint must never be copied into the generated asset tree.
test ! -e public/build/index.php
bun run typecheck
bun audit
test "$before" = "$(shasum -a 256 composer.lock bun.lock)"
unset TASKS_VITE_ORIGIN
mkdir -m 700 "$work/wrong-sessions"
if TASKS_SESSION_DIR="$work/wrong-sessions" bun x playwright test --list >"$work/invalid-storage.out" 2>&1; then
  echo 'Expected rejection of unrelated session storage' >&2
  exit 1
fi
grep -q 'Expected private session storage in the runner-owned temporary copy' "$work/invalid-storage.out"
M2_DEV=0 bun run test
TASKS_VITE_ORIGIN=http://127.0.0.1:45173 M2_DEV=1 bun run test
test "$before" = "$(shasum -a 256 composer.lock bun.lock)"
