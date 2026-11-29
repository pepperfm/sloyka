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
  || project !== join(work, 'examples', 'tasks')
  || !statSync(join(work, '.m2-disposable')).isFile()
  || realpathSync(storage) !== join(work, 'sessions')
  || !statSync(storage).isDirectory()
  || (statSync(storage).mode & 0o777) !== 0o700) {
  throw new Error('Expected private session storage in the runner-owned temporary copy')
}

export default defineConfig({
  testDir: './tests',
  testMatch: dev ? 'hmr.spec.ts' : 'tasks.spec.ts',
  workers: 1,
  timeout: 30000,
  use: { baseURL: 'http://127.0.0.1:45174', browserName: 'chromium' },
  webServer: [
    ...(dev ? [{ command: 'bun run dev', url: 'http://127.0.0.1:45173/build/@vite/client', reuseExistingServer: false, timeout: 20000 }] : []),
    { command: 'php -S 127.0.0.1:45174 -t public router.php', url: 'http://127.0.0.1:45174/tasks', reuseExistingServer: false, timeout: 20000 }
  ]
})
