import { chromium } from 'playwright'
import { expect } from '@playwright/test'
import { createHash } from 'node:crypto'
import { readFile, writeFile } from 'node:fs/promises'

const origin = process.argv[2]
const mode = process.argv[3]
const manifest = process.argv[4]
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(origin)) throw new Error('Expected loopback origin')
async function verifyWelcomeHmr(page, componentFile) {
  const title = 'Your application is ready.'
  const updated = title + ' HMR probe'
  const original = await readFile(componentFile, 'utf8')
  expect(original).toContain(title)
  let connected = false
  page.on('console', message => {
    if (message.text().includes('[vite] connected.')) connected = true
  })
  expect((await page.goto(origin + '/'))?.status()).toBe(200)
  await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible()
  await expect.poll(() => connected).toBe(true)
  await page.evaluate(() => { window.__sloykaHmrProbe = 'retained' })
  try {
    await writeFile(componentFile, original.replace(title, updated))
    await expect(page.getByRole('heading', { name: updated, exact: true })).toBeVisible()
    expect(await page.evaluate(() => window.__sloykaHmrProbe)).toBe('retained')
  } finally {
    await writeFile(componentFile, original)
  }
}

const browser = await chromium.launch({ headless: true })
try {
  const page = await browser.newPage()
  const errors = []
  page.on('pageerror', e => errors.push(e.message))
  if (mode === 'welcome-hmr') {
    await verifyWelcomeHmr(page, manifest)
  } else if (mode === 'welcome' || mode === 'typed-navigation' || mode === 'generated-navigation') {
    const requested = []
    page.on('request', request => requested.push(request.url()))
    expect((await page.goto(origin + '/'))?.status()).toBe(200)
    await expect(page.getByRole('heading', { name: 'Your application is ready.', exact: true })).toBeVisible()
    expect(requested.some(url => url.startsWith(origin + '/build/assets/') && url.endsWith('.js'))).toBe(true)
    expect(requested.every(url => url.startsWith(origin + '/'))).toBe(true)
    expect(requested.some(url => url.includes('@vite/client'))).toBe(false)
    if (mode === 'welcome') {
      await expect(page.getByRole('link')).toHaveCount(0)
      expect((await page.request.get(origin + '/tasks')).status()).toBe(404)
    } else if (mode === 'generated-navigation') {
      await page.evaluate(() => { window.__sloykaNavigationProbe = 'retained' })
      await page.getByRole('link', { name: 'Open generated page' }).click()
      await expect(page).toHaveURL(origin + '/generated')
      await expect(page.getByRole('heading', { name: 'Generated', exact: true })).toBeVisible()
      expect(await page.evaluate(() => window.__sloykaNavigationProbe)).toBe('retained')
      await page.goBack()
      await expect(page).toHaveURL(origin + '/')
      await expect(page.getByRole('heading', { name: 'Your application is ready.', exact: true })).toBeVisible()
      expect(await page.evaluate(() => window.__sloykaNavigationProbe)).toBe('retained')
      expect((await page.goto(origin + '/generated'))?.status()).toBe(200)
      await expect(page.getByRole('heading', { name: 'Generated', exact: true })).toBeVisible()
    } else {
      await page.evaluate(() => { window.__sloykaNavigationProbe = 'retained' })
      await page.getByRole('link', { name: 'Open about page' }).click()
      await expect(page).toHaveURL(origin + '/about/Ada')
      await expect(page.getByRole('heading', { name: 'About Ada' })).toBeVisible()
      expect(await page.evaluate(() => window.__sloykaNavigationProbe)).toBe('retained')
      await page.getByRole('link', { name: 'Back home' }).click()
      await expect(page).toHaveURL(origin + '/')
      await expect(page.getByRole('heading', { name: 'Your application is ready.', exact: true })).toBeVisible()
      expect(await page.evaluate(() => window.__sloykaNavigationProbe)).toBe('retained')
      expect((await page.goto(origin + '/about/Grace'))?.status()).toBe(200)
      await expect(page.getByRole('heading', { name: 'About Grace' })).toBeVisible()
    }
  } else {
    const version = createHash('sha256').update(await readFile(manifest)).digest('hex')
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
  }
  expect(errors).toEqual([])
  console.log('Browser ' + mode + ' PASS')
} finally {
  await browser.close()
}
