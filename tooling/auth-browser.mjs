import assert from 'node:assert/strict'
import { createHash } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { chromium } from 'playwright'

const origin = process.argv[2]
assert.match(origin, /^http:\/\/127\.0\.0\.1:\d+$/)
const version = createHash('sha256').update(await readFile(process.argv[3])).digest('hex')
const headers = { 'X-Inertia': 'true', 'X-Inertia-Version': version, Accept: 'text/html, application/xhtml+xml' }
const browser = await chromium.launch({ headless: true })

async function get(context, path, status, extra = {}) {
  const response = await context.request.get(origin + path, { headers: { ...headers, ...extra }, maxRedirects: 0 })
  assert.equal(response.status(), status, path)
  return response
}

async function post(context, path, status, data = {}, token, extra = {}) {
  const response = await context.request.post(origin + path, {
    headers: { ...headers, ...(token ? { 'X-CSRF-Token': token } : {}), ...extra },
    data, maxRedirects: 0,
  })
  assert.equal(response.status(), status, path)
  return response
}

async function login(page, name) {
  await page.goto(origin + '/tasks')
  await page.getByRole('heading', { name: 'Sign in' }).waitFor()
  await page.getByLabel('Login', { exact: true }).fill(name)
  await page.getByLabel('Password', { exact: true }).fill('fixture-' + name)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.getByRole('heading', { name: 'Tasks for ' + name }).waitFor()
}

function clean(document, keys) {
  assert.deepEqual(Object.keys(document.props).sort(), [...keys, 'errors'].sort())
  assert.doesNotMatch(JSON.stringify(document), /password_hash|fixture-alice|fixture-bob|_sloyka\.auth|\$2y\$/)
}

try {
  const alice = await browser.newContext()
  const bob = await browser.newContext()
  const a = await alice.newPage()
  const b = await bob.newPage()
  const errors = []
  a.on('pageerror', error => errors.push(error.message))
  b.on('pageerror', error => errors.push(error.message))
  await a.goto(origin + '/login')
  for (const name of ['alice', 'missing-fixture']) {
    await a.getByLabel('Login', { exact: true }).fill(name)
    await a.getByLabel('Password', { exact: true }).fill('wrong-fixture')
    const failure = a.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/login'))
    await a.getByRole('button', { name: 'Sign in' }).click()
    assert.equal((await failure).status(), 303)
    await a.getByRole('alert').filter({ hasText: 'Invalid credentials' }).waitFor()
    assert.equal(await a.locator('iframe').count(), 0)
    assert.equal(await a.getByLabel('Password', { exact: true }).inputValue(), '')
    await a.reload()
    assert.equal(await a.getByText('Invalid credentials', { exact: true }).count(), 0)
  }
  await login(a, 'alice')
  await login(b, 'bob')
  await a.getByText('Alice original', { exact: true }).waitFor()
  await b.getByText('Bob original', { exact: true }).waitFor()
  assert.equal(await a.getByText('Bob original', { exact: true }).count(), 0)
  assert.equal(await b.getByText('Alice original', { exact: true }).count(), 0)

  const aliceDoc = await (await get(alice, '/tasks', 200)).json()
  clean(aliceDoc, ['user', 'tasks', 'taskToken', 'logoutToken'])
  assert.equal(aliceDoc.props.user, 'alice')
  await get(alice, '/tasks/2', 404)
  await get(bob, '/tasks/1', 404)
  await get(alice, '/tasks/999', 404)
  await post(alice, '/tasks/2/complete', 404, {}, aliceDoc.props.taskToken)
  await post(alice, '/tasks/1/complete', 403)
  await post(alice, '/tasks', 403, { title: 'Forbidden' })
  const title = '</script><script>window.__authXss=1</script>'
  await a.getByLabel('Title').fill(title)
  await a.getByRole('button', { name: 'Create task' }).click()
  await a.getByText(title, { exact: true }).waitFor()
  assert.equal(await a.evaluate(() => window.__authXss), undefined)
  await a.reload()
  await a.getByText(title, { exact: true }).waitFor()
  assert.equal(await a.evaluate(() => window.__authXss), undefined)
  const task = a.locator('li').filter({ hasText: title })
  await task.getByRole('button', { name: 'Complete' }).click()
  await task.getByText('Completed', { exact: false }).waitFor()
  await b.reload()
  assert.equal(await b.getByText(title, { exact: true }).count(), 0)
  await a.getByRole('button', { name: 'Sign out' }).click()
  await a.getByRole('heading', { name: 'Sign in' }).waitFor()
  await get(alice, '/tasks', 302)
  assert.deepEqual(errors, [])
  await alice.close()
  await bob.close()

  const guest = await browser.newContext()
  const loginDoc = await (await get(guest, '/login', 200)).json()
  clean(loginDoc, ['loginToken'])
  const before = (await guest.cookies()).find(c => c.name === 'SLOYKASID').value
  await post(guest, '/login', 403, { login: 'alice', password: 'fixture-alice' })
  const signedIn = await post(guest, '/login', 303, { login: 'alice', password: 'fixture-alice', next: 'https://evil.invalid/' }, loginDoc.props.loginToken)
  assert.equal(signedIn.headers().location, '/tasks')
  const after = (await guest.cookies()).find(c => c.name === 'SLOYKASID').value
  assert.notEqual(after, before)
  const head = await guest.request.head(origin + '/tasks', { headers, maxRedirects: 0 })
  assert.equal(head.status(), 200)
  assert.equal((await head.body()).length, 0)
  const prefetch = await (await get(guest, '/tasks', 200, { Purpose: 'prefetch' })).json()
  assert.equal(prefetch.flash, undefined)
  await get(guest, '/tasks', 409, { 'X-Inertia-Version': 'stale' })
  const first = await (await get(guest, '/tasks', 200)).json()
  assert.deepEqual(first.flash, { message: 'Signed in' })
  clean(first, ['user', 'tasks', 'taskToken', 'logoutToken'])
  const second = await (await get(guest, '/tasks', 200)).json()
  assert.equal(second.flash, undefined)
  await post(guest, '/tasks', 403, { title: 'Old CSRF' }, loginDoc.props.loginToken)
  await post(guest, '/logout', 403, {}, first.props.taskToken)
  const logout = await post(guest, '/logout', 303, {}, first.props.logoutToken)
  assert.equal(logout.headers().location, '/login')
  const signedOut = await (await get(guest, '/login', 200)).json()
  assert.deepEqual(signedOut.flash, { message: 'Signed out' })
  clean(signedOut, ['loginToken'])
  assert.equal((await (await get(guest, '/login', 200)).json()).flash, undefined)
  await get(guest, '/tasks', 401, { Accept: 'application/json' })
  const apiPage = await (await get(guest, '/login', 200)).json()
  const apiHeaders = { Accept: 'application/json' }
  const wrong = await post(guest, '/login', 401, { login: 'bob', password: 'wrong-fixture' }, apiPage.props.loginToken, apiHeaders)
  const missing = await post(guest, '/login', 401, { login: 'unknown-api', password: 'wrong-fixture' }, apiPage.props.loginToken, apiHeaders)
  assert.deepEqual(await wrong.json(), await missing.json())
  for (let i = 0; i < 4; i++) {
    await post(guest, '/login', 401, { login: 'throttle-fixture', password: 'wrong-fixture' }, apiPage.props.loginToken, apiHeaders)
  }
  await post(guest, '/login', 401, { login: 'throttle-fixture', password: 'wrong-fixture' }, apiPage.props.loginToken, apiHeaders)
  const throttled = await post(guest, '/login', 429, { login: 'throttle-fixture', password: 'wrong-fixture' }, apiPage.props.loginToken, apiHeaders)
  assert.ok(Number(throttled.headers()['retry-after']) > 0)
  const browserThrottle = await post(guest, '/login', 303, { login: 'throttle-fixture', password: 'wrong-fixture' }, apiPage.props.loginToken)
  assert.equal(browserThrottle.headers().location, '/login')
  assert.ok(Number(browserThrottle.headers()['retry-after']) > 0)
  assert.deepEqual((await (await get(guest, '/login', 200)).json()).props.errors, { login: 'Too many attempts' })
  await guest.close()
  console.log('Two browser sessions, owned create/complete, direct denials, escaped props, CSRF, HEAD/prefetch/version and one-time auth flash PASS')
} finally {
  await browser.close()
}
