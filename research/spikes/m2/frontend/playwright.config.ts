import { defineConfig } from '@playwright/test'

const dev = process.env.M2_DEV === '1'

export default defineConfig({
  testDir: './tests',
  workers: 1,
  timeout: 30000,
  use: { baseURL: 'http://127.0.0.1:45174', browserName: 'chromium' },
  webServer: [
    ...(dev ? [{ command: 'bun run dev', url: 'http://127.0.0.1:45173/build/@vite/client', reuseExistingServer: false, timeout: 15000 }] : []),
    { command: 'php -S 127.0.0.1:45174 -t public router.php', url: 'http://127.0.0.1:45174/tasks', reuseExistingServer: false, timeout: 15000 }
  ]
})
