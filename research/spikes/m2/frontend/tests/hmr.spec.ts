import { expect, test } from '@playwright/test'
import { readFile, writeFile } from 'node:fs/promises'

// The runner copies source into a disposable directory before executing this test.
if (process.env.M2_DEV === '1') {
  test('Vue HMR keeps the browser document', async ({ page }) => {
    if (process.env.M2_DISPOSABLE !== '1') throw new Error('Use the disposable runner for HMR')
    await page.goto('/tasks')
    const link = page.getByRole('link', { name: 'Show task' })
    await expect(link).toBeVisible()
    const identity = await page.evaluate(() => performance.timeOrigin)
    const source = new URL('../src/Index.vue', import.meta.url)
    const original = await readFile(source, 'utf8')
    try {
      await writeFile(source, original.replace('Show task', 'Open task'))
      await expect(page.getByRole('link', { name: 'Open task' })).toBeVisible()
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(identity)
    } finally {
      await writeFile(source, original)
    }
  })
}
