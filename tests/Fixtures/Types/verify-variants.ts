import { route as empty, type RouteCall as EmptyCall } from './routes-empty'
import { route as fixed, type RouteCall as StaticCall } from './routes-static'
import { route as dynamic, type RouteCall as DynamicCall } from './routes-dynamic'
import { route as mixed, type RouteCall as MixedCall } from './routes-mixed'

function checkTypes(none: EmptyCall, stat: StaticCall, dyn: DynamicCall, mix: MixedCall) {
  empty(...none)
  fixed(...stat)
  dynamic(...dyn)
  mixed(...mix)
  // @ts-expect-error no callable names
  empty('tasks.index')
  // @ts-expect-error static route has no params
  fixed('tasks.index', {})
  // @ts-expect-error dynamic route requires params
  dynamic('tasks.show')
  // @ts-expect-error mixed route requires correlated args
  mixed('tasks.show')
  // @ts-expect-error unsupported names
  fixed('tasks.show')
}
void checkTypes

if (fixed('tasks.index') !== '/tasks' || dynamic('tasks.show', { id: 42 }) !== '/tasks/42'
    || dynamic('probe.slug', { slug: 'x_9' }) !== '/probe/x_9'
    || mixed('tasks.index') !== '/tasks' || mixed('tasks.show', { id: 1 }) !== '/tasks/1') {
  throw new Error('Route variant URL mismatch')
}

for (const invoke of [
  () => Reflect.apply(empty, undefined, []),
  () => Reflect.apply(empty, undefined, ['tasks.index']),
  () => Reflect.apply(fixed, undefined, ['tasks.index', {}]),
  () => Reflect.apply(dynamic, undefined, ['tasks.show']),
  () => Reflect.apply(dynamic, undefined, ['tasks.show', { id: 0 }]),
  () => Reflect.apply(mixed, undefined, ['tasks.show', { id: '1' }]),
]) {
  let rejected = false
  try { invoke() } catch { rejected = true }
  if (!rejected) throw new Error('Invalid route variant call accepted')
}
