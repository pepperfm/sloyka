import assert from 'node:assert/strict'
import { existsSync } from 'node:fs'
import { database, closeDatabase, createTask, listTasks } from '../server/utils/database.ts'

const { PROFILE_DB_HOST: host, PROFILE_DB_NAME: name, PROFILE_DB_USER: role, PROFILE_DB_MARKER: marker } = process.env
try {
  assert.ok(host && /^\/(?:private\/)?tmp\/m4-pg-[a-zA-Z0-9_-]+\/sock$/.test(host) && existsSync(host))
  assert.equal(name, 'nuxt')
  assert.ok(role === 'nuxt_owner' || role === 'nuxt_runtime')
  assert.ok(marker && /^[a-f0-9]{32}$/.test(marker))
  const pool = database()
  const { rows } = await pool.query('SELECT current_database() AS db, current_user AS role, marker FROM runner_guard.identity')
  if (rows[0]?.db !== name || rows[0]?.role !== role || rows[0]?.marker !== marker) {
    console.error('Wrong owned target')
    process.exitCode = 1
  } else {
  if (process.argv[2] === 'rollback') {
    assert.equal(role, 'nuxt_runtime')
    assert.equal((await listTasks()).length, 20)
    const client = await pool.connect()
    try {
      await client.query('BEGIN')
      try {
        await client.query('INSERT INTO tasks(title) VALUES ($1)', ['rollback A'])
        await client.query('INSERT INTO tasks(title) VALUES ($1)', ['rollback B'])
        assert.equal((await client.query('SELECT count(*)::int AS n FROM tasks')).rows[0].n, 22)
        throw new Error('Intentional failure')
      } catch (error) {
        assert.equal(error.message, 'Intentional failure')
        await client.query('ROLLBACK')
      }
      assert.equal((await client.query('SELECT count(*)::int AS n FROM tasks')).rows[0].n, 20)
      await client.query('BEGIN')
      try {
        await client.query('INSERT INTO tasks(title) VALUES ($1)', [''])
        throw new Error('Constraint absent')
      } catch (error) {
        assert.equal(error.code, '23514')
        await client.query('ROLLBACK')
      }
      assert.equal((await client.query('SELECT count(*)::int AS n FROM tasks')).rows[0].n, 20)
    } finally { client.release() }
  }
  console.log('Owned Nuxt identity/operation PASS')
  }
} catch (error) {
  console.error('Nuxt probe failed:', error.name)
  process.exitCode = 1
} finally {
  await closeDatabase()
}
