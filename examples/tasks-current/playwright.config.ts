import { defineConfig } from '@playwright/test'
import { realpathSync, statSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { basename, dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const dev = process.env.M2_DEV === '1'
if (process.env.M2_DISPOSABLE !== '1' || !process.env.TASKS_SESSION_DIR) {
  throw new Error('Use verify-browser.sh (disposable copy and session storage required)')
}
const project = realpathSync(fileURLToPath(new URL('.', import.meta.url)))
const work = dirname(dirname(project))
const storage = process.env.TASKS_SESSION_DIR
if (dirname(work) !== realpathSync(tmpdir())
  || !basename(work).startsWith('framework-m2.')
  || project !== join(work, 'examples', 'tasks-current')
  || !statSync(join(work, '.m2-disposable')).isFile()
  || realpathSync(storage) !== join(work, 'sessions')
  || !statSync(storage).isDirectory()
  || (statSync(storage).mode & 0o777) !== 0o700) {
  throw new Error('Expected private session storage in the runner-owned temporary copy')
}

// Shape guard here; verify-m2.py checks the real application's connection
// identity before launching any browser scenario.
if (process.env.TASKS_DB_NAME !== 'framework'
  || process.env.TASKS_DB_USER !== 'framework_runtime'
  || !/^\/(?:private\/)?tmp\/m4-pg-[a-zA-Z0-9_-]+\/sock$/.test(process.env.TASKS_DB_SOCKET ?? '')
  || !/^[a-f0-9]{32}$/.test(process.env.TASKS_DB_MARKER ?? '')) {
  throw new Error('Expected runner-owned PostgreSQL target')
}

const httpPort = Number(process.env.M2_HTTP_PORT)
const vitePort = Number(process.env.M2_VITE_PORT)
if (![httpPort, vitePort].every(port => Number.isInteger(port) && port > 1023 && port <= 65535) || httpPort === vitePort) {
  throw new Error('Expected distinct runner-owned loopback ports')
}

export default defineConfig({
  testDir: './tests',
  testMatch: dev ? 'hmr.spec.ts' : 'tasks.spec.ts',
  workers: 1,
  timeout: 30000,
  use: { baseURL: `http://127.0.0.1:${httpPort}`, browserName: 'chromium' }
})
