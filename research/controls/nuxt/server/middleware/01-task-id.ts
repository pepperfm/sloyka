export default defineEventHandler(event => {
  // Validate the original request target before Nitro parses encoded delimiters.
  const path = event.node.req.url?.split('?')[0] ?? ''
  if (path === '/api/tasks' || path === '/api/tasks/') return
  if (!path.startsWith('/api/tasks/')) return
  const match = /^\/api\/tasks\/([1-9][0-9]*)(?:\/complete)?$/.exec(path)
  if (match?.[0] !== path || taskId(match?.[1]) === null) {
    throw createError({ statusCode: 404 })
  }
})
