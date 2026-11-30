import { chromium } from 'playwright'
import { expect } from '@playwright/test'
import { createHash } from 'node:crypto'
import { readFile } from 'node:fs/promises'

const origin = process.argv[2]
const mode = process.argv[3]
const manifest = process.argv[4]
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(origin)) throw new Error('Expected loopback origin')
const version = createHash('sha256').update(await readFile(manifest)).digest('hex')
const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const errors = []
  page.on('pageerror', e => errors.push(e.message))
  expect((await page.goto(origin + '/tasks'))?.status()).toBe(200)
  await expect(page.getByRole('heading', { name: 'Tasks', exact: true })).toBeVisible()
  if (mode === 'create') {
    await expect(page.getByText('No tasks yet.')).toBeVisible()
    const headers = { 'X-Inertia': 'true', 'X-Inertia-Version': version }
    // A real rejected mutation, not a mock of the backend.
    const rejected = await page.request.post(origin + '/tasks', {
      headers, data: { title: 'Forbidden mutation' }, maxRedirects: 0,
    })
    expect(rejected.status()).toBe(403)
    const field = page.getByRole('textbox', { name: 'Title' })
    const save = page.getByRole('button', { name: 'Save' })
    await field.fill('x'.repeat(121))
    await save.click()
    await expect(page.getByText('Use at most 120 characters.')).toBeVisible()
    await field.fill('Installed Sloyka')
    await save.click()
    await expect(page.getByRole('link', { name: 'Installed Sloyka' })).toBeVisible()
    await page.getByRole('link', { name: 'Installed Sloyka' }).click()
    await expect(page.getByRole('heading', { name: 'Installed Sloyka' })).toBeVisible()
    await page.getByRole('button', { name: 'Complete' }).click()
    await expect(page.getByText('Completed', { exact: true })).toBeVisible()
  } else if (mode === 'restart') {
    await expect(page.getByRole('link', { name: 'Installed Sloyka' })).toBeVisible()
    await page.getByRole('link', { name: 'Installed Sloyka' }).click()
    await expect(page.getByText('Completed', { exact: true })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Complete' })).toHaveCount(0)
  } else {
    throw new Error('Unknown browser mode')
  }
  expect(errors).toEqual([])
  console.log('Browser ' + mode + ' PASS')
} finally {
  await browser.close()
}
