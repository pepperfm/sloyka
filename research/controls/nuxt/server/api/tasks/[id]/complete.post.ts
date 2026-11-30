export default defineEventHandler(async event => {
  const path = event.node.req.url?.split('?')[0] ?? ''
  const match = /^\/api\/tasks\/([1-9][0-9]*)\/complete$/.exec(path)
  const id = taskId(match?.[1])
  if (match?.[0] !== path) throw createError({ statusCode: 404 })
  if (id === null) throw createError({ statusCode: 404 })
  let completed
  try { completed = await completeTask(id) }
  catch { throw createError({ statusCode: 500, statusMessage: 'Internal Server Error' }) }
  if (!completed) throw createError({ statusCode: 404 })
  return { id }
})
