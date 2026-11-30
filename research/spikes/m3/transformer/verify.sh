#!/usr/bin/env bash
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
root="$(cd "$here/../../../.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir "$tmp/transformer" "$tmp/generated" "$tmp/second" "$tmp/frontend"
cp "$here/composer.json" "$here/composer.lock" "$here/generate.php" "$tmp/transformer/"
cp -R "$here/fixtures" "$tmp/transformer/"
# Only the explicit source declarations are copied, not the runtime vendor.
source="$tmp/source"
for file in packages/frontend/src/PageProps.php examples/tasks/src/TaskData.php examples/tasks/src/CreateTaskInput.php research/spikes/m3/contracts/WireContracts.php; do
    mkdir -p "$source/$(dirname "$file")"
    cp "$root/$file" "$source/$file"
done
php "$root/research/spikes/m3/verify-declarations.php" "$tmp/cold-missing" export > "$tmp/snapshot.json"
test ! -e "$tmp/cold-missing"
cp -R "$source" "$tmp/other-source"
cat > "$tmp/transformer/phpstan.neon" <<EOF
parameters:
    level: 8
    scanFiles:
        - $source/packages/frontend/src/PageProps.php
        - $source/examples/tasks/src/TaskData.php
        - $source/examples/tasks/src/CreateTaskInput.php
        - $source/research/spikes/m3/contracts/WireContracts.php
EOF
(
    cd "$tmp/transformer"
    composer validate --strict
    composer install --no-interaction --prefer-dist
    composer check-platform-reqs
    composer audit --locked
    vendor/bin/phpstan analyse --level=8 --no-progress generate.php fixtures
    php generate.php "$tmp/generated"
    php generate.php "$tmp/second"
    cmp "$tmp/generated/contracts.ts" "$tmp/second/contracts.ts"
    php generate.php "$tmp/generated" wire "$source" "$tmp/snapshot.json"
    php generate.php "$tmp/second" wire "$tmp/other-source" "$tmp/snapshot.json"
    cmp "$tmp/generated/wire-contracts.ts" "$tmp/second/wire-contracts.ts"
    if grep -Fq 'privateValue' "$tmp/generated/wire-contracts.ts"; then
        echo 'Private field leaked into generated types' >&2
        exit 1
    fi
    for pair in 'unknown:Unsupported TypeScript node' 'raw:Unsupported type override' 'override:Unsupported type override' 'reference:Unresolved reference' 'collision:Duplicate or unnamed type'; do
        mode="${pair%%:*}"
        expected="${pair#*:}"
        if php generate.php "$tmp/second" "$mode" > "$tmp/$mode.log" 2>&1; then
            echo "Unexpected success: $mode" >&2
            exit 1
        fi
        grep -F "$expected" "$tmp/$mode.log"
        cmp "$tmp/generated/contracts.ts" "$tmp/second/contracts.ts"
    done
)
git -C "$root" archive afbf7a0:examples/tasks | tar -x -C "$tmp/frontend"
cp "$tmp/generated/contracts.ts" "$tmp/frontend/src/contracts.ts"
cp "$here/fixtures/typecheck.ts" "$tmp/frontend/src/probe-types.ts"
cp "$tmp/generated/wire-contracts.ts" "$tmp/frontend/src/wire-contracts.ts"
php "$root/research/spikes/m3/contracts/emit-typescript.php" > "$tmp/frontend/src/wire-check.ts"
python3 - "$tmp/frontend/src/Pages/Tasks/Index.vue" <<'PY'
from pathlib import Path
import sys
p = Path(sys.argv[1])
s = p.read_text()
a = s.index("import type { Task }")
b = s.index("\n\nfunction submit()", a)
s = s[:a] + """import type { IndexProps, CreateTaskWire } from '../../contracts'

const props = defineProps<IndexProps>()
type FormState = { -readonly [K in keyof CreateTaskWire]: CreateTaskWire[K] }
const form = useForm<FormState>({ title: '' })
""" + s[b:]
p.write_text(s)
PY
(
    cd "$tmp/frontend"
    bun install --frozen-lockfile
    bun run build
    bun run typecheck
    bash "$root/research/spikes/m3/routes/verify.sh" "$tmp/frontend/node_modules/.bin/tsc" "$tmp/snapshot.json"
    php "$root/research/spikes/m3/contracts/emit-typescript.php" negative > src/wire-check.ts
    if bun run typecheck > "$tmp/wire-negative.log" 2>&1; then
        echo 'Missing expected wire mismatch diagnostic' >&2
        exit 1
    fi
    grep -E 'wire-check.ts.*TS2353.*label' "$tmp/wire-negative.log"
    grep -E 'wire-check.ts.*TS2322.*number.*string' "$tmp/wire-negative.log"
    php "$root/research/spikes/m3/contracts/emit-typescript.php" > src/wire-check.ts
    python3 - <<'PY'
from pathlib import Path
p = Path('src/Pages/Tasks/Index.vue')
s = p.read_text()
assert '{{ task.title }}' in s
p.write_text(s.replace('{{ task.title }}', '{{ task.nonexistent }}'))
PY
    if bun run typecheck > "$tmp/negative.log" 2>&1; then
        echo 'Missing expected template diagnostic' >&2
        exit 1
    fi
    grep -E 'Index.vue.*TS2339.*nonexistent' "$tmp/negative.log"
)
echo 'Standalone transformer / pinned Vue probe PASS.'
