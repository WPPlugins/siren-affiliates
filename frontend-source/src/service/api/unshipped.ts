/**
 * Stands in for an API client whose routes this edition does not ship.
 *
 * Each paid client picks between its real methods and this stand-in on a
 * build flag (`import.meta.env.FEATURE_*`). Vite replaces the flag with a
 * literal, so a build without the feature drops the real client, and its
 * route paths never reach the bundle.
 *
 * Every call rejects at once, without a request. Screens check the same flag
 * before they call, so a call that reaches here is a screen that forgot to,
 * and it fails as loudly as a missing route would.
 */
export function unshipped<T extends object>(feature: string): T {
  return new Proxy({} as T, {
    get: (_target, property) =>
      typeof property === 'symbol' || property === 'then'
        ? undefined
        : () => Promise.reject(new Error(`${feature} is not part of this edition of Siren.`)),
  })
}
