/**
 * The JSX runtime of the WordPress builds.
 *
 * The WordPress builds compile `react/jsx-runtime` (our JSX, and the
 * dependencies that import it) to this module (frontend/vite.config.ts,
 * siren-wordpress-react). It makes every element with `createElement` from
 * the React WordPress loads, so the elements always have the shape that
 * React expects, whichever version WordPress ships.
 *
 * WordPress registers its own `react-jsx-runtime` script only from 6.6, and
 * the plugin supports 6.4. Using this module on every version keeps one way
 * of making elements everywhere the plugin runs.
 *
 * `jsx(type, props, key)` passes children inside `props` and the key on its
 * own. `createElement(type, config)` with no further arguments keeps
 * `config.children` as the children and takes `key` and `ref` out of
 * `config`, so passing the key back into the config gives the same element.
 * When the props carry a key too, from a spread, React keeps the props key,
 * so the key argument is used only when the props have none.
 *
 * `jsxs` is for static children, an array the compiler wrote out child by
 * child. Those need no keys, and React's development build stops checking
 * them only when they reach `createElement` as separate arguments. So `jsxs`
 * takes the array out of the props and spreads it. `jsx` leaves an array in
 * the props, so a `.map()` result keeps React's missing-key warning. An array
 * of fewer than two goes through `jsx`, because `createElement` would turn a
 * single spread child into a bare child instead of an array.
 * jsx-runtime.test.ts compares the elements with React's own, and renders
 * them to check the key warnings.
 */
import { createElement, Fragment, type ReactElement } from 'react'

const create = createElement as (type: unknown, config: Record<string, unknown>, ...children: unknown[]) => ReactElement

export { Fragment }

function withKey(config: Record<string, unknown>, key: unknown): Record<string, unknown> {
  return key === undefined || config.key !== undefined ? config : { ...config, key }
}

export function jsx(type: unknown, props: Record<string, unknown>, key?: unknown): ReactElement {
  return create(type, withKey(props, key))
}

export function jsxs(type: unknown, props: Record<string, unknown>, key?: unknown): ReactElement {
  const { children, ...rest } = props
  if (!Array.isArray(children) || children.length < 2) {
    return jsx(type, props, key)
  }
  return create(type, withKey(rest, key), ...children)
}
