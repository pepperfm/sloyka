#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
source_dir="$PWD"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
export PLAYWRIGHT_BROWSERS_PATH="$source_dir/.cache/playwright"
cp package.json bun.lock vite.config.ts tsconfig.json playwright.config.ts router.php "$work/"
cp -R src tests "$work/"
cd "$work"
mkdir public
bun install --frozen-lockfile
bun run build
bun run typecheck
bun audit
M2_DEV=0 M2_DISPOSABLE=0 bun run test
M2_DEV=1 M2_DISPOSABLE=1 bun run test
