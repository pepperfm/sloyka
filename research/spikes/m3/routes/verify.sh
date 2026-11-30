#!/usr/bin/env bash
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
root="$(cd "$here/../../../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

snapshot="${2:-$tmp/snapshot.json}"
if [[ $# -lt 2 ]]; then
    php "$root/research/spikes/m3/verify-declarations.php" "$tmp/cold-missing" export > "$snapshot"
fi
php "$here/oracle.php" "$snapshot" export > "$tmp/cold-routes.ts"
php "$here/oracle.php" "$snapshot" > "$tmp/route-data.ts"
cp "$here/verify.ts" "$tmp/verify.ts"
tsc="${1:-$root/examples/tasks/node_modules/.bin/tsc}"
cd "$tmp"
"$tsc" --strict --noEmit --target ES2022 --module ESNext --moduleResolution bundler "$tmp/verify.ts"
bun "$tmp/verify.ts"
