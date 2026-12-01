import { expect, test } from '@playwright/test'
import { readFile, writeFile } from 'node:fs/promises'

test('Vue HMR keeps document identity', async ({ page }) => {
  await page.goto('/tasks')
  await expect(page.getByText('No tasks yet.')).toBeVisible()
  const identity = await page.evaluate(() => performance.timeOrigin)
  const source = new URL('../src/Pages/Tasks/Index.vue', import.meta.url)
  const original = await readFile(source, 'utf8')
  try {
    await writeFile(source, original.replace('No tasks yet.', 'No tasks today.'))
    await expect(page.getByText('No tasks today.')).toBeVisible()
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(identity)
  } finally { await writeFile(source, original) }
})

test('dev server does not serve private PHP, storage or vendor files', async ({ request }) => {
  const { mkdir, rm, symlink } = await import('node:fs/promises')
  const root = new URL('../', import.meta.url)
  const files = ['storage/sessions/sess_review_fixture', 'vendor/review-fixture.txt', 'src/review-fixture.php', '.env.review', 'review-private.txt']
  const content = 'review-private-fixture-not-a-secret'
  try {
    await mkdir(new URL('storage/sessions/', root), { recursive: true })
    for (const file of files) await writeFile(new URL(file, root), content)
    await symlink(new URL(files[0], root), new URL('src/review-link.txt', root))
    await symlink(new URL('storage/sessions/', root), new URL('src/review-link-dir', root))
    for (const file of ['src/review-link.txt', 'src/review-link-dir/sess_review_fixture', '%73torage/sessions/sess_review_fixture']) {
      for (const suffix of ['', '?raw', '?url']) {
        const response = await request.get(`http://127.0.0.1:${process.env.M2_VITE_PORT}/build/` + file + suffix)
        expect(response.status(), file + suffix).toBeGreaterThanOrEqual(400)
        expect(await response.text()).not.toContain(content)
      }
    }
    for (const file of [...files, 'bootstrap.php', 'composer.lock']) {
      const absolute = new URL(file, root).pathname
      for (const path of ['/build/' + file, '/build/@fs' + absolute, '/build/' + file + '?raw', '/build/' + file + '?url']) {
        const response = await request.get(`http://127.0.0.1:${process.env.M2_VITE_PORT}` + path)
        expect(response.status(), path).toBeGreaterThanOrEqual(400)
        expect(await response.text(), path).not.toContain(content)
      }
    }
  } finally {
    for (const file of [...files, 'src/review-link.txt', 'src/review-link-dir']) {
      await rm(new URL(file, root), { force: true })
    }
  }
})
