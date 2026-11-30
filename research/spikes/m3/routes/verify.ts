import { routeData, oracle } from './route-data'
import { coldRouteData } from './cold-routes'

type Name = keyof typeof routeData
type Spec<N extends Name> = typeof routeData[N]['params']
type Params<N extends Name> = {
  [K in keyof Spec<N>]: Spec<N>[K] extends 'positiveInt' ? number : string
}
type RouteCall = {
  [N in Name]: keyof Spec<N> extends never ? [name: N] : [name: N, params: Params<N>]
}[Name]

function safePath(path: string): string {
  if (!/^\/(?:[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*)?$/.test(path)
    || new URL(path, 'https://example.test').pathname !== path) throw new Error('Unsafe path')
  return path
}

function route(...call: RouteCall): string {
  const [name, ...args] = call
  if (typeof name !== 'string' || !Object.hasOwn(routeData, name)) throw new Error('Unknown route')
  const definition = routeData[name]
  const keys = Object.keys(definition.params)
  if (keys.length === 0) {
    if (args.length !== 0) throw new Error('Unexpected params')
    return safePath(definition.path)
  }
  const supplied: unknown = args[0]
  if (args.length !== 1 || typeof supplied !== 'object' || supplied === null
    || (Object.getPrototypeOf(supplied) !== Object.prototype && Object.getPrototypeOf(supplied) !== null)
    || Reflect.ownKeys(supplied).length !== keys.length) throw new Error('Invalid params')

  let path: string = definition.path
  for (const key of keys) {
    const descriptor = Object.getOwnPropertyDescriptor(supplied, key)
    if (!descriptor || !('value' in descriptor)) throw new Error('Missing own value')
    const value: unknown = descriptor.value
    const kind: unknown = Object.getOwnPropertyDescriptor(definition.params, key)?.value
    if (kind === 'positiveInt') {
      if (typeof value !== 'number' || !Number.isSafeInteger(value) || value <= 0) throw new Error('Invalid integer')
      path = path.replace('{' + key + '}', String(value))
    } else if (kind === 'asciiSlug') {
      if (typeof value !== 'string' || value.length === 0 || /[^A-Za-z0-9_-]/.test(value)) throw new Error('Invalid slug')
      path = path.replace('{' + key + '}', value)
    } else throw new Error('Unsupported profile')
  }
  return safePath(path)
}

function assert(condition: boolean, message: string): void {
  if (!condition) throw new Error(message)
}

for (const name of Object.keys(coldRouteData) as (keyof typeof coldRouteData)[]) {
  assert(JSON.stringify(coldRouteData[name]) === JSON.stringify(routeData[name]), 'Cold export differs from oracle')
}
for (const [name, params, expected] of oracle) {
  const actual = Reflect.apply(route, undefined, Object.keys(params).length ? [name, params] : [name])
  assert(actual === expected, 'PHP/TS parity mismatch: ' + name)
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
  assert(failed, 'Accepted forbidden args: ' + String(args[0]))
}

// Type-level controls are checked by tsc, never executed.
function compileOnly(name: 'tasks.index' | 'tasks.show', call: RouteCall): void {
  // @ts-expect-error union name is not correlated with required parameters
  route(name)
  // @ts-expect-error union name is not correlated with supplied parameters
  route(name, { id: 1 })
  route(...call)
  if (name === 'tasks.show') route(name, { id: 1 })
  else route(name)
  route('tasks.index')
  route('tasks.show', { id: 1 })
  route('probe.slug', { slug: 'x' })
  // @ts-expect-error unknown name
  route('tasks.renamed')
  // @ts-expect-error mandatory parameter
  route('tasks.show')
  // @ts-expect-error invalid scalar type
  route('tasks.show', { id: '1' })
  // @ts-expect-error excess literal key
  route('tasks.show', { id: 1, extra: 2 })
  // @ts-expect-error no-parameter route
  route('tasks.store', {})
}
void compileOnly
// Mutate only the disposable generated fixture, not runtime metadata.
const literal = routeData['tasks.index']
const originalPath = literal.path
const unsafeLiterals = ['/x/../tasks', '//outside.test', '/%2F', '/x/./tasks', '/x?y', '/x#y', '/x\\y', '/x\n']
for (const path of unsafeLiterals) {
  Reflect.set(literal, 'path', path)
  try {
    let rejected = false
    try { route('tasks.index') } catch { rejected = true }
    assert(rejected, 'Accepted unsafe literal path')
  } finally { Reflect.set(literal, 'path', originalPath) }
}
console.log('Route parity: ' + oracle.length + ' accepted; ' + (rejected.length + unsafeLiterals.length) + ' rejected.')
