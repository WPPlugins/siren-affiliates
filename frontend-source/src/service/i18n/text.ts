import { fill } from '@core/fill'

export { fill }

type Translate = (text: string) => string

/** Names as one phrase: "A", "A and B", "A, B and C". */
export function namesList(names: string[], translate: Translate): string {
  if (names.length < 2) return names.join('')
  return fill(translate('{names} and {last}'), { names: names.slice(0, -1).join(', '), last: names[names.length - 1] })
}
