import { route, type RouteCall } from './generated/routes'
import type { PageMap, ProtocolProps } from './generated/pages'
import type { CreateTaskWire } from './generated/contracts'
import { oracle, index, empty, show, wire } from './oracle'

for (const [name, params, expected] of oracle) {
  const actual = Reflect.apply(route, undefined, Object.keys(params).length ? [name, params] : [name])
  if (actual !== expected) throw new Error('PHP/TS route mismatch: ' + name)
}
const extra = { id: 1, extra: 2 }
const rejected: unknown[][] = [
  ['bad'], ['__proto__'], ['constructor'], ['tasks.index', {}], ['tasks.store', null],
  ['tasks.show'], ['tasks.show', {}], ['tasks.show', { id: '1' }], ['tasks.show', extra],
  ['tasks.show', Object.create({ id: 1 })], ['tasks.show', { get id() { return 1 } }],
  ['tasks.show', { id: 1, [Symbol('extra')]: 2 }], ['tasks.show', { id: 1 }, {}],
  ...[0, -1, 1.5, Infinity, NaN, Number.MAX_SAFE_INTEGER + 1].map(id => ['tasks.show', { id }]),
  ...['', 'a b', 'é', '%', '/', '\\', '.', '..', '?', '#', '%2F', 'a/b', 'a\n'].map(slug => ['probe.slug', { slug }]),
]
for (const args of rejected) {
  let failed = false
  try { Reflect.apply(route, undefined, args) } catch { failed = true }
  if (!failed) throw new Error('Accepted forbidden args: ' + String(args[0]))
}
function compileOnly(name: 'tasks.index' | 'tasks.show', call: RouteCall, errors: ProtocolProps): void {
  // @ts-expect-error union name lacks correlated args
  route(name)
  // @ts-expect-error union name lacks correlated args
  route(name, { id: 1 })
  route(...call)
  route('tasks.index')
  route('tasks.show', { id: 1 })
  // @ts-expect-error unknown name
  route('tasks.renamed')
  // @ts-expect-error mandatory parameter
  route('tasks.show')
  // @ts-expect-error wrong parameter type
  route('tasks.show', { id: '1' })
  // @ts-expect-error extra literal parameter
  route('tasks.show', { id: 1, extra: 2 })
  // @ts-expect-error no-parameter route
  route('tasks.store', {})
  // @ts-expect-error required csrf absent on show
  const wrong: PageMap['Tasks/Show'] = { task: show.task, errors: {} }
  route('tasks.complete', { id: 1 })
  // @ts-expect-error required completion id
  route('tasks.complete')
  // @ts-expect-error required csrf absent
  const missing: PageMap['Tasks/Index'] = { tasks: [], errors: {} }
  // @ts-expect-error literal page deliberately excluded
  type Literal = PageMap['Literal']
  // @ts-expect-error invalid wire
  const badWire: CreateTaskWire = { title: 1 }
  // @ts-expect-error potentially missing error
  errors.errors.title.trim()
  const okay = errors.errors.title?.trim()
  void [wrong, missing, badWire, okay]
}
void compileOnly
if (index.tasks.length !== 1 || empty.tasks.length !== 0 || show.task.title !== 'Задача' || wire.title !== 'title') {
  throw new Error('Wire fixture mismatch')
}
console.log('Production generator parity: ' + oracle.length + ' accepted; ' + rejected.length + ' rejected.')
