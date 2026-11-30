export default defineEventHandler(event => {
  const origin = process.env.PROFILE_ORIGIN
  if (!origin) throw createError({ statusCode: 500, statusMessage: 'Internal Server Error' })
  const expected = new URL(origin).host
  if (getHeader(event, 'host') !== expected || getHeader(event, 'x-forwarded-host')) {
    throw createError({ statusCode: 400, statusMessage: 'Bad Request' })
  }
  const supplied = getHeader(event, 'origin')
  if (supplied && supplied !== origin && !['GET', 'HEAD', 'OPTIONS'].includes(event.method)) {
    throw createError({ statusCode: 403, statusMessage: 'Forbidden' })
  }
})
