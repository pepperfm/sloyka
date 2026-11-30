export default defineEventHandler(async () => {
  try { return await listTasks() }
  catch { throw createError({ statusCode: 500, statusMessage: 'Internal Server Error' }) }
})
