import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './protocol-tests',
  workers: 1,
  timeout: 30000,
  use: { baseURL: 'http://127.0.0.1:45174', browserName: 'chromium' },
  webServer: {
    command: 'php -S 127.0.0.1:45174 -t public ../protocol/router.php',
    url: 'http://127.0.0.1:45174/tasks',
    reuseExistingServer: false,
    timeout: 15000
  }
})
