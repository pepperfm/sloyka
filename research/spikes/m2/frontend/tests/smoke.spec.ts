import { expect, test } from '@playwright/test'

test('standalone Nuxt UI, Inertia links and form', async ({ page }) => {
  const errors: string[] = []
  page.on('pageerror', error => errors.push(error.message))
  const initial = await page.goto('/tasks')
  expect(initial?.status()).toBe(200)
  const heading = page.getByRole('heading', { name: 'Task list' })
  await expect(heading).toBeVisible()
  await expect(heading).toHaveCSS('font-weight', '700')
  const identity = await page.evaluate(() => performance.timeOrigin)
  const detail = page.waitForResponse(response => response.url().endsWith('/show') && response.request().headers()['x-inertia'] === 'true')
  await page.getByRole('link', { name: 'Show task' }).click()
  expect((await detail).headers()['x-inertia']).toBe('true')
  await expect(page.getByRole('heading', { name: 'Task detail' })).toBeVisible()
  expect(await page.evaluate(() => performance.timeOrigin)).toBe(identity)
  await page.getByRole('link', { name: 'Back to tasks' }).click()
  await expect(heading).toBeVisible()
  await page.getByRole('textbox', { name: 'Title' }).fill('A task')
  const post = page.waitForResponse(response => response.request().method() === 'POST' && response.url().endsWith('/tasks'))
  await page.getByRole('button', { name: 'Save' }).click()
  const submitted = await post
  expect(submitted.request().postDataJSON()).toEqual({ title: 'A task' })
  expect(submitted.status()).toBe(303)
  expect(submitted.headers()['location']).toBe('/show')
  await expect(page.getByRole('heading', { name: 'Task detail' })).toBeVisible()
  expect(await page.evaluate(() => performance.timeOrigin)).toBe(identity)
  expect(errors).toEqual([])
})

test('fixture rejects an absent title instead of always redirecting', async ({ request }) => {
  const response = await request.post('/tasks', { data: {}, maxRedirects: 0 })
  expect(response.status()).toBe(422)
})
