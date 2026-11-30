import pg from 'pg'

let connection: pg.Pool | undefined

export function database() {
  if (connection) return connection
  const { PROFILE_DB_HOST, PROFILE_DB_PORT, PROFILE_DB_NAME, PROFILE_DB_USER, PROFILE_DB_PASSWORD } = process.env
  if (!PROFILE_DB_HOST || !PROFILE_DB_PORT || !PROFILE_DB_NAME || !PROFILE_DB_USER || !PROFILE_DB_PASSWORD
    || !/^[0-9]+$/.test(PROFILE_DB_PORT) || Number(PROFILE_DB_PORT) < 1 || Number(PROFILE_DB_PORT) > 65535) {
    throw new Error('Missing or invalid PostgreSQL configuration')
  }
  connection = new pg.Pool({
    host: PROFILE_DB_HOST, port: Number(PROFILE_DB_PORT), database: PROFILE_DB_NAME,
    user: PROFILE_DB_USER, password: PROFILE_DB_PASSWORD, ssl: false, connectionTimeoutMillis: 3000
  })
  return connection
}

export async function closeDatabase() {
  const pool = connection
  connection = undefined
  await pool?.end()
}

export function taskId(raw: string | undefined) {
  if (!raw || !/^[1-9]/.test(raw) || /[^0-9]/.test(raw) || raw.length > 16 || (raw.length === 16 && raw > '9007199254740991')) {
    return null
  }
  return Number(raw)
}

interface TaskRow extends pg.QueryResultRow {
  id: string
  title: string
  completed: boolean
  created_at: Date
}

export function taskWire(row: TaskRow) {
  const id = Number(row.id)
  if (!Number.isSafeInteger(id) || id < 1 || typeof row.completed !== 'boolean') throw new Error('Invalid task record')
  return { id, title: row.title, completed: row.completed, created_at: row.created_at.toISOString().replace(/\.\d{3}Z$/, 'Z') }
}

export async function listTasks() {
  return (await database().query<TaskRow>('SELECT id, title, completed, created_at FROM tasks ORDER BY id')).rows.map(taskWire)
}

export async function findTask(id: number) {
  const result = await database().query<TaskRow>('SELECT id, title, completed, created_at FROM tasks WHERE id = $1', [id])
  return result.rows[0] ? taskWire(result.rows[0]) : null
}

export async function createTask(title: string) {
  const result = await database().query<TaskRow>('INSERT INTO tasks(title) VALUES ($1) RETURNING id,title,completed,created_at', [title])
  if (!result.rows[0]) throw new Error('Missing inserted task')
  return taskWire(result.rows[0])
}

export async function completeTask(id: number) {
  return (await database().query('UPDATE tasks SET completed = TRUE WHERE id = $1 RETURNING id', [id])).rowCount === 1
}
