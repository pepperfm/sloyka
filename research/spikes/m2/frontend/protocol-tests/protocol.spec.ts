import { expect, test } from '@playwright/test'
import { writeFile } from 'node:fs/promises'

const v1 = 'spike-v1'
const v2 = 'spike-v2'
const versionPath = process.env.M2_VERSION_PATH
const headers = (version = v1) => ({ 'X-Inertia': 'true', 'X-Inertia-Version': version })

test.beforeEach(async () => {
  if (process.env.M2_DISPOSABLE !== '1' || !versionPath) throw new Error('Use disposable protocol runner')
  await writeFile(versionPath, v1)
})

test('real navigation, history, validation, CSRF, XSS and private responses', async ({ page }) => {
  let dialogs = 0
  page.on('dialog', async dialog => { dialogs++; await dialog.dismiss() })
  const initial = await page.goto('/tasks')
  expect(initial?.headers()['cache-control']).toContain('no-store')
  expect(initial?.headers()['vary']?.toLowerCase()).toContain('x-inertia')
  expect(initial?.headers()['vary']?.toLowerCase()).toContain('accept-encoding')
  const start = await page.evaluate(() => performance.timeOrigin)
  await page.getByRole('link', { name: 'Show task' }).click()
  await expect(page.getByRole('heading', { name: 'Task detail' })).toBeVisible()
  await page.goBack()
  await expect(page.getByRole('heading', { name: 'Task list' })).toBeVisible()
  await page.goForward()
  await expect(page.getByRole('heading', { name: 'Task detail' })).toBeVisible()
  await page.getByRole('link', { name: 'Back to tasks' }).click()
  await expect(page.getByRole('heading', { name: 'Task list' })).toBeVisible()
  expect(await page.evaluate(() => performance.timeOrigin)).toBe(start)

  const field = page.getByRole('textbox', { name: 'Title' })
  const invalid = 'x'.repeat(81)
  await field.fill(invalid)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByText('This value is too long', { exact: false })).toBeVisible()
  await expect(field).toHaveValue(invalid)
  const json = await page.request.get('/tasks', { headers: headers() })
  expect(json.headers()['x-inertia']).toBe('true')
  expect(json.headers()['cache-control']).toContain('private')
  expect(json.headers()['cache-control']).toContain('no-store')
  expect((await json.json()).props.errors).toEqual({})
  expect((await page.request.post('/tasks', { data: { title: 'without csrf' }, maxRedirects: 0 })).status()).toBe(403)

  const payload = '</script><img src=x onerror=alert(1)>'
  await field.fill(payload)
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByText(payload, { exact: true })).toBeVisible()
  const reloaded = await page.reload()
  expect(await reloaded?.text()).not.toContain(payload)
  await expect(page.getByText(payload, { exact: true })).toBeVisible()
  expect(await page.locator('img[src="x"]').count()).toBe(0)
  expect(dialogs).toBe(0)
})

test('old-version POST mutates once, redirected GET reloads', async ({ page }) => {
  await page.goto('/tasks')
  const start = await page.evaluate(() => performance.timeOrigin)
  await page.getByRole('textbox', { name: 'Title' }).fill('Exactly once')
  const posts: number[] = []
  page.on('response', response => {
    if (response.request().method() === 'POST' && response.url().endsWith('/tasks')) posts.push(response.status())
  })
  await writeFile(versionPath!, v2)
  const conflict = page.waitForResponse(response => response.status() === 409)
  await page.getByRole('button', { name: 'Save' }).click()
  const response = await conflict
  expect(response.request().method()).toBe('GET')
  expect(response.headers()['x-inertia-location']).toBe('http://127.0.0.1:45174/tasks')
  expect(response.headers()['x-inertia-version']).toBe(v2)
  expect(response.headers()['x-inertia']).toBeUndefined()
  await expect(page.getByText('Exactly once', { exact: true })).toBeVisible()
  expect(await page.evaluate(() => performance.timeOrigin)).not.toBe(start)
  expect(posts).toEqual([303])
  const data = await (await page.request.get('/tasks', { headers: headers(v2) })).json()
  expect(data.props.tasks).toEqual([{ title: 'Exactly once' }])
})

test('flash survives HEAD, prefetch, another page and version mismatch', async ({ request }) => {
  const first = await request.get('/tasks', { headers: headers() })
  const { csrf } = (await first.json()).props
  const post = await request.post('/tasks', {
    headers: { ...headers(), 'X-CSRF-Token': csrf },
    data: { title: '' },
    maxRedirects: 0
  })
  expect(post.status()).toBe(303)
  expect(post.headers()['location']).toBe('/tasks')
  const head = await request.head('/tasks', { headers: headers() })
  expect(head.status()).toBe(200)
  expect(await head.text()).toBe('')
  for (const purpose of ['Purpose', 'Sec-Purpose']) {
    const prefetch = await request.get('/tasks', { headers: { ...headers(), [purpose]: 'prefetch' } })
    expect((await prefetch.json()).props.errors.title).toBeTruthy()
  }
  expect((await request.get('/show', { headers: headers() })).status()).toBe(200)
  await writeFile(versionPath!, v2)
  const mismatch = await request.get('/tasks', { headers: headers() })
  expect(mismatch.status()).toBe(409)
  expect(mismatch.headers()['x-inertia']).toBeUndefined()
  expect(mismatch.headers()['x-inertia-location']).toBe('http://127.0.0.1:45174/tasks')
  expect(mismatch.headers()['cache-control']).toContain('no-store')
  expect(await mismatch.text()).toBe('')
  const missingVersion = await request.get('/tasks', { headers: { 'X-Inertia': 'true' } })
  expect(missingVersion.status()).toBe(409)
  const full = await request.get('/tasks', { headers: { ...headers(v2), 'X-Inertia-Partial-Component': 'Index', 'X-Inertia-Partial-Data': 'title' } })
  expect(full.status()).toBe(200)
  const payload = await full.json()
  expect(payload.props.errors.title).toBeTruthy()
  expect(payload.props.tasks).toEqual([])
  expect(payload.props.csrf).toBeTruthy()
  expect((await (await request.get('/tasks', { headers: headers(v2) })).json()).props.errors).toEqual({})
})

test('old-version invalid POST preserves errors for the full reload', async ({ page }) => {
  await page.goto('/tasks')
  const start = await page.evaluate(() => performance.timeOrigin)
  await page.getByRole('textbox', { name: 'Title' }).fill('x'.repeat(81))
  await writeFile(versionPath!, v2)
  const conflict = page.waitForResponse(response => response.status() === 409)
  await page.getByRole('button', { name: 'Save' }).click()
  expect((await conflict).request().method()).toBe('GET')
  await expect(page.getByText('This value is too long', { exact: false })).toBeVisible()
  expect(await page.evaluate(() => performance.timeOrigin)).not.toBe(start)
  const data = await (await page.request.get('/tasks', { headers: headers(v2) })).json()
  expect(data.props.tasks).toEqual([])
  expect(data.props.errors).toEqual({})
})

test('non-Inertia response triggers upstream httpException event', async ({ page }) => {
  await page.goto('/tasks')
  await page.evaluate(() => document.addEventListener('inertia:httpException', event => {
    event.preventDefault()
    document.body.dataset.invalidResponse = 'yes'
  }))
  const response = page.waitForResponse(r => r.url().endsWith('/invalid'))
  await page.getByRole('link', { name: 'Invalid response' }).click()
  expect(await (await response).text()).toBe('Non-Inertia fixture')
  await expect(page.locator('body')).toHaveAttribute('data-invalid-response', 'yes')
  await expect(page.getByRole('heading', { name: 'Task list' })).toBeVisible()
  await expect(page).toHaveURL(/\/tasks$/)
})

test('validation negotiation and successful retry without intermediate GET', async ({ request }) => {
  const first = await request.get('/tasks', { headers: headers() })
  const { csrf } = (await first.json()).props
  for (const [accept, inertia] of [
    ['application/json, text/plain, */*', undefined],
    ['application/json; q=1, text/html; q=0.1', undefined],
    ['application/json', 'false'],
    ['application/json', '0'],
  ] as const) {
    const response = await request.post('/tasks', {
      headers: { Accept: accept, 'X-CSRF-Token': csrf, ...(inertia === undefined ? {} : { 'X-Inertia': inertia }) },
      data: { title: '' }, maxRedirects: 0
    })
    expect(response.status(), accept + ' / ' + inertia).toBe(422)
    expect((await response.json()).errors.title).toBeTruthy()
    expect(response.headers()['cache-control']).toContain('no-store')
    expect((await (await request.get('/tasks', { headers: headers() })).json()).props.errors).toEqual({})
  }
  for (const [accept, inertia] of [
    ['text/html;q=1, application/json;q=0.5', undefined],
    ['application/json;q=0, text/html', undefined],
    ['application/json', 'true'],
    ['application/json', '1'],
    ['application/json', 'TRUE'],
  ] as const) {
    const response = await request.post('/tasks', {
      headers: { Accept: accept, 'X-CSRF-Token': csrf, ...(inertia === undefined ? {} : { 'X-Inertia': inertia }) },
      data: { title: '' }, maxRedirects: 0
    })
    expect(response.status(), accept + ' / ' + inertia).toBe(303)
    expect(response.headers()['location']).toBe('/tasks')
  }
  // No GET between the invalid submissions and a successful retry.
  const saved = await request.post('/tasks', {
    headers: { ...headers(), 'X-CSRF-Token': csrf },
    data: { title: 'Retry succeeded' }, maxRedirects: 0
  })
  expect(saved.status()).toBe(303)
  const result = await (await request.get('/tasks', { headers: headers() })).json()
  expect(result.props.tasks).toEqual([{ title: 'Retry succeeded' }])
  expect(result.props.errors).toEqual({})
})
