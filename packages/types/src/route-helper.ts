export type RouteName = keyof typeof routeData;
type Spec<N extends RouteName> = typeof routeData[N]['params'];
type Params<N extends RouteName> = {
  [K in keyof Spec<N>]: Spec<N>[K] extends 'positiveInt' ? number : string;
};
export type RouteCall = {
  [N in RouteName]: keyof Spec<N> extends never ? [name: N] : [name: N, params: Params<N>];
}[RouteName];

function safePath(path: string): string {
  if (!/^\/(?:[A-Za-z0-9_-]+(?:\/[A-Za-z0-9_-]+)*)?$/.test(path)
    || new URL(path, 'https://example.test').pathname !== path) throw new Error('Unsafe path');
  return path;
}

// The public tuple union stays narrow; JS inputs are validated independently.
type RuntimeRoute = {
  readonly path: string;
  readonly params: Readonly<Record<string, 'positiveInt' | 'asciiSlug'>>;
};
const runtimeRoutes: Readonly<Record<string, RuntimeRoute>> = routeData;

export function route(...call: RouteCall): string;
export function route(...call: unknown[]): string {
  const [name, ...args] = call;
  if (typeof name !== 'string' || !Object.hasOwn(runtimeRoutes, name)) throw new Error('Unknown route');
  const definition = runtimeRoutes[name];
  if (!definition) throw new Error('Unknown route');
  const keys = Object.keys(definition.params);
  if (keys.length === 0) {
    if (args.length !== 0) throw new Error('Unexpected params');
    return safePath(definition.path);
  }
  const supplied: unknown = args[0];
  if (args.length !== 1 || typeof supplied !== 'object' || supplied === null
    || (Object.getPrototypeOf(supplied) !== Object.prototype && Object.getPrototypeOf(supplied) !== null)
    || Reflect.ownKeys(supplied).length !== keys.length) throw new Error('Invalid params');

  let path: string = definition.path;
  for (const key of keys) {
    const descriptor = Object.getOwnPropertyDescriptor(supplied, key);
    if (!descriptor || !('value' in descriptor)) throw new Error('Missing own value');
    const value: unknown = descriptor.value;
    const kind: unknown = Object.getOwnPropertyDescriptor(definition.params, key)?.value;
    if (kind === 'positiveInt') {
      if (typeof value !== 'number' || !Number.isSafeInteger(value) || value <= 0) throw new Error('Invalid integer');
      path = path.replace('{' + key + '}', String(value));
    } else if (kind === 'asciiSlug') {
      if (typeof value !== 'string' || value.length === 0 || /[^A-Za-z0-9_-]/.test(value)) throw new Error('Invalid slug');
      path = path.replace('{' + key + '}', value);
    } else throw new Error('Unsupported profile');
  }
  return safePath(path);
}
