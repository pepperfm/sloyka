import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import { resolve } from 'node:path'

const [app, base, mode = 'a2'] = process.argv.slice(2)
const require = createRequire(resolve(app, 'package.json'))
const { chromium } = require('@playwright/test')
const browser = await chromium.launch({ headless: true })
const context = await browser.newContext({ viewport: { width: 1280, height: 800 } })
const page = await context.newPage()
const scenarios = []
const title = '<img src=x onerror=window.profileAXss=1>'
const mark = name => { scenarios.push(name); console.log('PASS', name) }
try {
  if (mode === 'restart') {
    await page.goto(base + '/tasks/21')
    await page.getByRole('heading', { name: title, exact: true }).waitFor()
    await page.getByText('Completed', { exact: true }).waitFor()
    assert.equal(await page.evaluate(() => window.profileAXss), undefined)
    mark('browser-restart')
  } else {
  await page.goto(base + '/tasks')
  await page.getByRole('heading', { name: 'Task list' }).waitFor()
  const links = page.getByRole('link', { name: /^Task \d{2}$/ })
  await links.last().waitFor()
  assert.equal(await links.count(), 20)
  assert.deepEqual(await links.allTextContents(), Array.from({length: 20}, (_, i) => 'Task ' + String(i + 1).padStart(2, '0')))
  await page.getByRole('link', { name: 'Task 03', exact: true }).click()
  await page.getByRole('heading', { name: 'Task 03', exact: true }).waitFor()
  await page.getByText('Completed', { exact: true }).waitFor()
  assert.equal(await page.locator('time').getAttribute('datetime'), '2026-01-01T00:02:00Z')
  await page.getByRole('link', { name: 'Back to tasks' }).click()
  await page.getByRole('heading', { name: 'Task list' }).waitFor()
  mark('list-detail')
  if (mode === 'a2') {
    // Validate the visible page, not just the native JSON API. SPA shell may return 200.
    for (const id of ['999', '01', '1%20', '1%0A', '1%09', '1%3Fignored', '1%23fragment', '9007199254740992']) {
      const response = await page.goto(base + '/tasks/' + id)
      if (response?.status() !== 404) {
        await page.getByRole('heading', { name: '404', exact: true }).waitFor({ timeout: 5000 })
      }
      assert.equal(await page.getByRole('button', { name: 'Complete' }).count(), 0, 'Invalid page exposes mutation: ' + id)
    }
    await page.goto(base + '/tasks')
    await page.getByRole('heading', { name: 'Task list' }).waitFor()
    await page.getByLabel('Title').fill('x'.repeat(121))
    await page.getByRole('button', { name: 'Save' }).click()
    await page.getByText(/120/).first().waitFor()
    assert.equal(await page.getByLabel('Title').inputValue(), 'x'.repeat(121))
    assert.equal(await links.count(), 20)
    mark('browser-invalid-title')
    await page.getByLabel('Title').fill(title)
    await page.getByRole('button', { name: 'Save' }).click()
    // Native redirect/navigation may land on the card or list.
    await page.waitForURL(/\/tasks(?:\/21)?$/)
    const card = page.getByRole('heading', { name: title, exact: true })
    const link = page.getByRole('link', { name: title, exact: true })
    await card.or(link).waitFor()
    if (await link.isVisible()) await link.click()
    await card.waitFor()
    assert.equal(await page.evaluate(() => window.profileAXss), undefined)
    assert.match(page.url(), /\/tasks\/21$/)
    await page.getByRole('button', { name: 'Complete' }).click()
    await page.getByText('Completed', { exact: true }).waitFor()
    assert.equal(await page.getByRole('button', { name: 'Complete' }).count(), 0)
    await page.reload()
    await page.getByText('Completed', { exact: true }).waitFor()
    const other = await browser.newContext({ viewport: { width: 1280, height: 800 } })
    try {
      const second = await other.newPage()
      await second.goto(base + '/tasks/21')
      await second.getByRole('heading', { name: title, exact: true }).waitFor()
      await second.getByText('Completed', { exact: true }).waitFor()
    } finally { await other.close() }
    mark('browser-create-complete')
  }
  }
  assert.equal(scenarios.length, mode === 'a2' ? 3 : 1)
} finally {
  await browser.close()
}
