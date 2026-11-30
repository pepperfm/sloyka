export default defineEventHandler(async event => {
  const content = getHeader(event, 'content-type')?.split(';')[0]
  if (content !== 'application/json') throw createError({ statusCode: 415 })
  let body: unknown
  try {
    const raw = await readRawBody(event, false)
    if (!raw) throw new Error()
    body = JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(raw))
  } catch { throw createError({ statusCode: 400 }) }
  if (!body || typeof body !== 'object' || Array.isArray(body)) throw createError({ statusCode: 400 })
  const result = taskInput.safeParse(body)
  if (!result.success) {
    throw createError({ statusCode: 422, statusMessage: 'Validation failed', data: { errors: { title: result.error.issues[0]?.message ?? 'Enter a title.' } } })
  }
  try {
    const task = await createTask(result.data.title)
    setResponseStatus(event, 201)
    return { id: task.id }
  } catch { throw createError({ statusCode: 500, statusMessage: 'Internal Server Error' }) }
})
