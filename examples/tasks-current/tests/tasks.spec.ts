import { expect, test, type Page } from '@playwright/test'
import { readFile, writeFile, readdir, unlink, symlink, stat } from 'node:fs/promises'
import { createHash } from 'node:crypto'
import { execFileSync } from 'node:child_process'
import { join } from 'node:path'

const manifest = new URL('../public/build/.vite/manifest.json', import.meta.url)
const version = (body: string) => createHash('sha256').update(body).digest('hex')
const headers = (v: string) => ({ 'X-Inertia': 'true', 'X-Inertia-Version': v })
const field = (page: Page) => page.getByRole('textbox', { name: 'Title' })
const save = (page: Page) => page.getByRole('button', { name: 'Save' })
async function open(page: Page) {
  const response = await page.goto('/tasks')
  expect(response?.status()).toBe(200)
  await expect(page.getByRole('heading', { name: 'Tasks', exact: true })).toBeVisible()
  return response!
}

test('case-sensitive PHP registry and Vue pages agree', async () => {
  const php = "require 'vendor/autoload.php'; $registry = new Sloyka\\Frontend\\Pages\\PageRegistry(); (require 'pages.php')($registry); echo json_encode(array_column($registry->metadata(), 'component'));"
  const registered: string[] = JSON.parse(execFileSync('php', ['-r', php], { encoding: 'utf8' }))
  const files = await readdir(new URL('../src/Pages/Tasks/', import.meta.url))
  const names = files.filter(name => name.endsWith('.vue')).map(name => 'Tasks/' + name.slice(0, -4))
  expect(names.sort()).toEqual(registered.sort())
})

test('form, SPA navigation, history, private data and production assets', async ({ page, browser }) => {
  const errors: string[] = []
  const assets: string[] = []
  page.on('pageerror', error => errors.push(error.message))
  page.on('response', r => {
    if (r.url().includes('/build/assets/') && r.ok()) assets.push(r.headers()['content-type'] ?? '')
  })
  const initial = await open(page)
  expect(initial.headers()['cache-control']).toContain('no-store')
  expect(initial.headers()['vary'].toLowerCase()).toContain('x-inertia')
  await expect(page.getByText('No tasks yet.')).toBeVisible()
  expect(await page.getByRole('heading', { name: 'Tasks', exact: true }).evaluate(el => getComputedStyle(el).fontSize)).toBe('24px')
  expect(assets.some(type => type.includes('javascript'))).toBe(true)
  expect(assets.some(type => type.includes('text/css'))).toBe(true)
  // Module preload responses can arrive after the initial page is visible.
  await expect.poll(() => assets.filter(type => type.includes('javascript')).length).toBeGreaterThanOrEqual(2)
  const start = await page.evaluate(() => performance.timeOrigin)
  const posts: number[] = []
  page.on('response', r => { if (r.request().method() === 'POST') posts.push(r.status()) })
  const sent: unknown[] = []
  page.on('request', request => {
    if (request.method() === 'POST' && new URL(request.url()).pathname === '/tasks') {
      sent.push(request.postDataJSON())
    }
  })
  const invalid = 'x'.repeat(121)
  await field(page).fill(invalid)
  let release = () => {}
  const gate = new Promise<void>(resolve => { release = resolve })
  await page.route('**/tasks', async route => {
    if (route.request().method() === 'POST') await gate
    await route.continue()
  })
  try {
    await save(page).click()
    await expect(save(page)).toBeDisabled()
  } finally { release() }
  await expect(page.getByText('Use at most 120 characters.')).toBeVisible()
  await expect(field(page)).toHaveValue(invalid)
  expect(posts).toEqual([303])
  await page.unroute('**/tasks')
  await expect(save(page)).toBeEnabled()
  const v = version(await readFile(manifest, 'utf8'))
  const fresh = await page.request.get('/tasks', { headers: headers(v) })
  expect(fresh.headers()['x-inertia']).toBe('true')
  expect((await fresh.json()).props.errors).toEqual({})
  await field(page).fill('First task')
  await save(page).click()
  await expect(page.getByRole('link', { name: 'First task' })).toBeVisible()
  await expect(field(page)).toHaveValue('')
  expect(posts).toEqual([303, 303])
  expect(sent).toEqual([{ title: invalid }, { title: 'First task' }])
  await expect(page.getByRole('link', { name: 'First task' })).toHaveAttribute('href', '/tasks/1')
  await page.getByRole('link', { name: 'First task' }).click()
  await expect(page.getByRole('heading', { name: 'First task' })).toBeVisible()
  await expect(page.getByText('Open', { exact: true })).toBeVisible()
  await page.goBack()
  await expect(page.getByRole('heading', { name: 'Tasks', exact: true })).toBeVisible()
  await page.goForward()
  await expect(page.getByRole('heading', { name: 'First task' })).toBeVisible()
  expect(await page.evaluate(() => performance.timeOrigin)).toBe(start)
  await page.getByRole('button', { name: 'Complete' }).click()
  await expect(page.getByText('Completed', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Complete' })).toHaveCount(0)
  await page.reload()
  await expect(page.getByRole('heading', { name: 'First task' })).toBeVisible()
  await expect(page.getByText('Completed', { exact: true })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Back to tasks' })).toHaveAttribute('href', '/tasks')
  await page.getByRole('link', { name: 'Back to tasks' }).click()
  await expect(page.getByRole('heading', { name: 'Tasks', exact: true })).toBeVisible()
  const other = await browser.newContext()
  try {
    const second = await other.newPage()
    await open(second)
    await expect(second.getByRole('link', { name: 'First task' })).toBeVisible()
    await expect(second.getByText('Completed', { exact: true })).toBeVisible()
    await expect(second.getByText('Use at most 120 characters.')).toHaveCount(0)
  } finally { await other.close() }
  expect(errors).toEqual([])
})

test('XSS remains literal in navigation and initial HTML', async ({ page }) => {
  const dialogs: string[] = []
  page.on('dialog', async d => { dialogs.push(d.message()); await d.dismiss() })
  await open(page)
  const payload = '</script><img src=x onerror=alert(1)> "Привет"'
  await field(page).fill(payload)
  await save(page).click()
  await expect(page.getByRole('link', { name: payload, exact: true })).toBeVisible()
  const response = await page.reload()
  expect(await response?.text()).not.toContain(payload)
  await expect(page.getByRole('link', { name: payload, exact: true })).toBeVisible()
  await expect(page.locator('img[src="x"]')).toHaveCount(0)
  expect(dialogs).toEqual([])
})

for (const invalid of [false, true]) {
  test('stale POST ' + (invalid ? 'preserves errors' : 'mutates once') + ' then GET reloads', async ({ page }) => {
    await open(page)
    const start = await page.evaluate(() => performance.timeOrigin)
    const original = await readFile(manifest, 'utf8')
    const changed = original + '\n'
    const posts: number[] = []
    page.on('response', r => { if (r.request().method() === 'POST') posts.push(r.status()) })
    await field(page).fill(invalid ? 'x'.repeat(121) : 'Exactly once')
    try {
      await writeFile(manifest, changed)
      const conflict = page.waitForResponse(r => r.status() === 409)
      await save(page).click()
      const response = await conflict
      expect(response.request().method()).toBe('GET')
      expect(response.headers()['x-inertia-location']).toBe(`http://127.0.0.1:${process.env.M2_HTTP_PORT}/tasks`)
      expect(response.headers()['x-inertia-version']).toBe(version(changed))
      expect(response.headers()['x-inertia']).toBeUndefined()
      if (invalid) await expect(page.getByText('Use at most 120 characters.')).toBeVisible()
      else await expect(page.getByRole('link', { name: 'Exactly once' })).toHaveCount(1)
      expect(await page.evaluate(() => performance.timeOrigin)).not.toBe(start)
      expect(posts).toEqual([303])
      const data = await (await page.request.get('/tasks', { headers: headers(version(changed)) })).json()
      expect(data.props.tasks).toHaveLength(invalid ? 0 : 1)
      expect(data.props.errors).toEqual({})
    } finally { await writeFile(manifest, original) }
  })
}

test('HTTP flash, CSRF, invalid media and private asset boundaries', async ({ request, browser }) => {
  const v = version(await readFile(manifest, 'utf8'))
  const h = headers(v)
  const first = await request.get('/tasks', { headers: h })
  const { csrf } = (await first.json()).props
  expect(csrf).toBeTruthy()
  const other = await browser.newContext()
  try {
    const foreign = await (await other.request.get(`http://127.0.0.1:${process.env.M2_HTTP_PORT}/tasks`, { headers: h })).json()
    expect(foreign.props.csrf).not.toBe(csrf)
    for (const token of ['', 'bad', foreign.props.csrf]) {
      const bad = await request.post('/tasks', { headers: { ...h, 'X-CSRF-Token': token }, data: { title: 'Forbidden' }, maxRedirects: 0 })
      expect(bad.status()).toBe(403)
      expect(bad.headers()['x-inertia']).toBeUndefined()
    }
  } finally { await other.close() }
  const auth = { ...h, 'X-CSRF-Token': csrf }
  const invalid = await request.post('/tasks', { headers: auth, data: { title: '' }, maxRedirects: 0 })
  expect(invalid.status()).toBe(303)
  expect(invalid.headers()['location']).toBe('/tasks')
  const head = await request.head('/tasks', { headers: h })
  expect(head.status()).toBe(200)
  expect(await head.text()).toBe('')
  for (const purpose of ['Purpose', 'Sec-Purpose']) {
    const prefetch = await request.get('/tasks', { headers: { ...h, [purpose]: 'prefetch' } })
    expect((await prefetch.json()).props.errors.title).toBeTruthy()
  }
  expect((await request.get('/tasks/999', { headers: h })).status()).toBe(404)
  expect((await request.get('/tasks', { headers: headers('stale') })).status()).toBe(409)
  const result = await (await request.get('/tasks', { headers: h })).json()
  expect(result.props.errors.title).toBeTruthy()
  expect(result.props.tasks).toEqual([])
  expect((await (await request.get('/tasks', { headers: h })).json()).props.errors).toEqual({})
  expect((await request.post('/tasks', { headers: { ...auth, 'Content-Type': 'application/json' }, data: '{' })).status()).toBe(400)
  expect((await request.post('/tasks', { headers: { ...auth, 'Content-Type': 'text/plain' }, data: 'title=a' })).status()).toBe(415)
  for (const path of ['/build/.vite/manifest.json', '/build/assets/missing.js', '/src/app.ts', '/vendor/autoload.php', '/storage/sessions', '/bootstrap.php', '/build/assets/%2e%2e/%2e%2e/bootstrap.php']) {
    const response = await request.get(path)
    expect(response.status(), path).toBe(404)
    expect(response.headers()['x-inertia']).toBeUndefined()
  }
  const graph = JSON.parse(await readFile(manifest, 'utf8'))
  const entry = '/build/' + graph['src/app.ts'].file
  expect((await request.get(entry)).status()).toBe(200)
  expect((await request.head(entry)).status()).toBe(200)
  expect((await request.get(entry, { headers: { Host: 'evil.invalid' } })).status()).toBe(400)
  expect((await request.get(entry, { headers: { 'X-HTTP-METHOD-OVERRIDE': 'POST' } })).status()).toBe(400)
  const hidden = new URL('../public/build/assets/.hidden.js', import.meta.url)
  const linked = new URL('../public/build/assets/private.js', import.meta.url)
  try {
    await writeFile(hidden, 'private fixture')
    await symlink(new URL('../bootstrap.php', import.meta.url), linked)
    for (const path of ['/build/assets/.hidden.js', '/build/assets/private.js', '/build/index.php']) {
      expect((await request.get(path)).status(), path).toBe(404)
    }
  } finally {
    await unlink(hidden)
    await unlink(linked)
  }
  const original = await readFile(manifest, 'utf8')
  try {
    await writeFile(manifest, '{}')
    const broken = await request.get('/tasks', { headers: h })
    expect(broken.status()).toBe(500)
    expect(broken.headers()['x-inertia']).toBeUndefined()
    expect(await broken.text()).not.toContain('manifest')
  } finally { await writeFile(manifest, original) }
  expect((await request.get('/tasks', { headers: h })).status()).toBe(200)
})

test('replaced session rejects old CSRF and upstream handles non-Inertia 404', async ({ page }) => {
  await open(page)
  const v = version(await readFile(manifest, 'utf8'))
  const h = headers(v)
  const { csrf } = (await (await page.request.get('/tasks', { headers: h })).json()).props
  await field(page).fill('Vanishing task')
  await save(page).click()
  await expect(page.getByRole('link', { name: 'Vanishing task' })).toBeVisible()
  const storage = process.env.TASKS_SESSION_DIR!
  const cookie = (await page.context().cookies()).find(c => c.name === 'TASKSID')
  expect(cookie?.value).toMatch(/^[a-zA-Z0-9,-]{22,250}$/)
  const other = await page.context().browser()!.newContext()
  try {
    await other.request.get(`http://127.0.0.1:${process.env.M2_HTTP_PORT}/tasks`)
    const foreign = (await other.cookies()).find(c => c.name === 'TASKSID')
    expect(foreign?.value).toMatch(/^[a-zA-Z0-9,-]{22,250}$/)
    expect(foreign!.value).not.toBe(cookie!.value)
    const file = join(storage, 'sess_' + cookie!.value)
    const foreignFile = join(storage, 'sess_' + foreign!.value)
    expect((await stat(file)).isFile()).toBe(true)
    await unlink(file)
    expect((await stat(foreignFile)).isFile()).toBe(true)
  } finally { await other.close() }
  await page.evaluate(() => document.addEventListener('inertia:httpException', event => {
    event.preventDefault()
    document.body.dataset.invalidResponse = 'yes'
  }))
  const missing = page.waitForResponse(r => r.status() === 404)
  // Navigate to an actually missing record through the normal Inertia link.
  await page.route('**/tasks/1', async route => {
    await route.continue({ url: new URL('/tasks/999', route.request().url()).href })
  })
  await page.getByRole('link', { name: 'Vanishing task' }).click()
  expect((await missing).headers()['x-inertia']).toBeUndefined()
  await expect(page.locator('body')).toHaveAttribute('data-invalid-response', 'yes')
  expect((await page.request.post('/tasks', { headers: { ...h, 'X-CSRF-Token': csrf }, data: { title: 'No' }, maxRedirects: 0 })).status()).toBe(403)
  await page.unroute('**/tasks/1')
  await page.reload()
  await expect(page.getByRole('link', { name: 'Vanishing task' })).toBeVisible()
})
