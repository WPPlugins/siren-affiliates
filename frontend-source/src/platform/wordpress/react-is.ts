/**
 * react-is for the WordPress builds. It knows the element symbols of React
 * 18 and React 19.
 *
 * Recharts reads `isFragment` from react-is to flatten children wrapped in a
 * Fragment. A WordPress build uses whatever React WordPress loads: React 18
 * from core, or React 19 when a plugin such as Gutenberg brings it. React 19
 * gives elements a new symbol, `react.transitional.element`, and each
 * published react-is knows only one of the two (17 and 18 the old one, 19 the
 * new one). The build maps `react-is` here, so recharts sees a Fragment on
 * either React.
 *
 * It exports only what the bundle imports. A dependency that imports any
 * other name fails the build, and the name can be added here then.
 */

const ELEMENT = new Set<unknown>([Symbol.for('react.element'), Symbol.for('react.transitional.element')])
const FRAGMENT = Symbol.for('react.fragment')

export function isElement(object: unknown): boolean {
  return typeof object === 'object' && object !== null && ELEMENT.has((object as { $$typeof?: unknown }).$$typeof)
}

export function isFragment(object: unknown): boolean {
  return isElement(object) && (object as { type?: unknown }).type === FRAGMENT
}
