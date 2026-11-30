import type { Additional, CreateTaskWire, IndexProps, State } from './contracts'

const valid: IndexProps = {
  tasks: [{ id: 1, title: 'task', completed: false, url: '/tasks/1' }],
  action: '/tasks',
  csrf: 'fixture',
  errors: {},
}
const nullable: Additional = { nullable: null, state: 'open' }
const optional: Additional = { nullable: 'x', optional: null, state: 'done' }
const wire: CreateTaskWire = { title: '' }

// @ts-expect-error nullable is required
const badNullable: Additional = { state: 'open' }
// @ts-expect-error enum has a closed set of values
const badState: State = 'unknown'
// @ts-expect-error wire requires a string title
const badWire: CreateTaskWire = { title: 1 }
// @ts-expect-error list element id must be numeric
const badList: IndexProps = { ...valid, tasks: [{ id: '1', title: 'x', completed: false, url: '/tasks/1' }] }

void [valid, nullable, optional, wire, badNullable, badState, badWire, badList]
