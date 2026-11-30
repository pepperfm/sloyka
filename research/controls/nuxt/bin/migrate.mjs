import pg from 'pg'
import { runner } from 'node-pg-migrate'
import { fileURLToPath } from 'node:url'

const { PROFILE_DB_HOST, PROFILE_DB_PORT, PROFILE_DB_NAME, PROFILE_DB_USER, PROFILE_DB_PASSWORD } = process.env
if (!PROFILE_DB_HOST || !PROFILE_DB_PORT || !PROFILE_DB_NAME || !PROFILE_DB_USER || !PROFILE_DB_PASSWORD
  || !/^\d+$/.test(PROFILE_DB_PORT) || Number(PROFILE_DB_PORT) < 1 || Number(PROFILE_DB_PORT) > 65535) {
  console.error('Missing or invalid PostgreSQL configuration')
  process.exit(2)
}
const direction = process.argv[2] ?? 'up'
if (!['up', 'down'].includes(direction)) process.exit(2)
const client = new pg.Client({
  host: PROFILE_DB_HOST, port: Number(PROFILE_DB_PORT), database: PROFILE_DB_NAME,
  user: PROFILE_DB_USER, password: PROFILE_DB_PASSWORD, ssl: false, connectionTimeoutMillis: 3000
})
try {
  await client.connect()
  await runner({
    dbClient: client, direction, dir: fileURLToPath(new URL('../migrations', import.meta.url)),
    migrationsTable: 'versions', migrationsSchema: 'task_migrations',
    schema: 'public', count: direction === 'down' ? 1 : Infinity,
    singleTransaction: true, log: () => {}
  })
  console.log('Migration completed.')
} catch (error) {
  console.error('Migration failed' + (typeof error?.code === 'string' && /^[0-9A-Z]{5}$/.test(error.code) ? ' (SQLSTATE ' + error.code + ')' : '.'))
  process.exitCode = 1
} finally {
  await client.end()
}
