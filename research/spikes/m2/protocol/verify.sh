#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
source_dir="$PWD"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
export PLAYWRIGHT_BROWSERS_PATH="$source_dir/frontend/.cache/playwright"
export M2_DISPOSABLE=1
root="$work/research/spikes/m2"
mkdir -p "$root"/{frontend,session,adapter,protocol} "$work/sessions"
cp -R "$source_dir/../../../packages" "$work/"
for fixture in session adapter; do
  cp "$source_dir/$fixture"/{composer.json,composer.lock} "$root/$fixture/"
  (cd "$root/$fixture"; composer install --no-dev --no-interaction --no-progress; composer check-platform-reqs --no-dev)
  cmp "$source_dir/$fixture/composer.lock" "$root/$fixture/composer.lock"
done
cp "$source_dir/session/"*.php "$root/session/"
cp "$source_dir/protocol/"*.php "$root/protocol/"
cp "$source_dir/frontend/"{package.json,bun.lock,vite.config.ts,tsconfig.json,protocol.config.ts} "$root/frontend/"
cp -R "$source_dir/frontend/"{src,protocol-tests} "$root/frontend/"
cd "$root/frontend"
mkdir public
bun install --frozen-lockfile
bun run build
bun run typecheck
export M2_SESSION_PATH="$work/sessions"
export M2_VERSION_PATH="$work/version"
for adapter in thin candidate; do
  printf 'spike-v1' > "$M2_VERSION_PATH"
  M2_ADAPTER="$adapter" bun run test --config protocol.config.ts
done
