/**
 * Keeps the reward a recipe's descriptions promise in step with the values
 * the merchant set.
 *
 * A catalog recipe's descriptions are written around its defaults: "Earn a
 * 20% commission on every sale you refer." When the merchant changes the rate
 * to 15, the payload pays 15 but the description, which collaborators read,
 * would still promise 20. This rewrites the default as written in the
 * descriptions to the value that will apply.
 *
 * It rewrites only what it can tell apart. A number field with a suffix is
 * found by its written form: "20%" for a percentage, "$25" or "$25.00" for an
 * amount in a currency or store credit, and "60 days" or "60-day" for a unit
 * such as days. A bare number, such as per-layer points, is too easy to
 * mistake for another number and is left alone, as are text and select
 * fields, which no catalog description quotes.
 *
 * The construct that owns a field (the program, group or distributor its path
 * points into) has its description rewritten. The recipe's own description is
 * rewritten only when the written default appears there once, belongs to no
 * other field, and appears in no other construct's description, so a value
 * that could mean something else is never changed.
 */

/** The parts of a field this needs. Catalog and add-on fields both fit. */
export interface DescribedField {
  path: string
  type: string
  default: string | number
  min?: number
  max?: number
  suffix?: string
}

type Payload = Record<string, unknown>

/** The payload sections whose entries carry their own description. */
const CONSTRUCT_SECTIONS = ['programs', 'programGroups', 'collaboratorGroups', 'distributors']

interface Rewrite {
  /** Matches the default as a description writes it. */
  pattern: RegExp
  /** The value as it should read, given the text that matched. */
  replace: (matched: string) => string
  /** The construct the field belongs to, as "section.key". */
  owner: string | null
  /** Identifies the written default, to spot two fields that share it. */
  token: string
}

/** Rewrite the payload's descriptions in place to match the applied values. */
export function rewriteDescribedValues(
  payload: Payload,
  fields: DescribedField[],
  values: Record<string, string | number>,
): void {
  const rewrites: Rewrite[] = []
  for (const field of fields) {
    const raw = values[field.path]
    if (raw === undefined || raw === '') continue
    const rewrite = rewriteFor(field, raw)
    if (rewrite) rewrites.push(rewrite)
  }
  if (rewrites.length === 0) return

  const constructs = constructDescriptions(payload)
  for (const rewrite of rewrites) {
    const owned = rewrite.owner ? constructs.get(rewrite.owner) : undefined
    if (owned) owned.set(replaceAll(owned.get(), rewrite))
  }

  if (typeof payload.description !== 'string') return
  let description = payload.description
  for (const rewrite of rewrites) {
    if (rewrites.some((other) => other !== rewrite && other.token === rewrite.token)) continue
    if (countMatches(payload.description, rewrite.pattern) !== 1) continue
    const elsewhere = [...constructs.entries()].some(
      ([key, construct]) => key !== rewrite.owner && countMatches(construct.original, rewrite.pattern) > 0,
    )
    if (elsewhere) continue
    description = replaceAll(description, rewrite)
  }
  payload.description = description
}

/** How to find and rewrite one field's default, or null when it can't be told apart. */
function rewriteFor(field: DescribedField, raw: string | number): Rewrite | null {
  if (field.type !== 'number') return null
  const suffix = (field.suffix ?? '').trim()
  if (suffix === '') return null

  const before = Number(field.default)
  const after = clamp(field, typeof raw === 'number' ? raw : parseFloat(raw))
  if (!Number.isFinite(before) || !Number.isFinite(after) || after === before) return null

  const number = numberPattern(before)
  const owner = ownerOf(field.path)

  if (suffix === '%') {
    return {
      pattern: new RegExp(`(?<![\\d.,])${number}%`, 'g'),
      replace: () => `${plain(after)}%`,
      owner,
      token: `${plain(before)}%`,
    }
  }

  const symbol = currencySymbol(suffix)
  if (symbol !== null) {
    const escaped = escapeRegExp(symbol)
    return {
      pattern: new RegExp(`${escaped}${number}(?![\\d]|[.,]\\d)`, 'g'),
      // Keep the cents when the description wrote them, and show them when
      // the new amount has any.
      replace: (matched) => `${symbol}${/[.,]\d/.test(matched) || !Number.isInteger(after) ? after.toFixed(2) : plain(after)}`,
      owner,
      token: `${symbol}${plain(before)}`,
    }
  }

  // A unit such as " days": match "60 days" or "60-day", and change the number.
  const unit = escapeRegExp(suffix.replace(/s$/i, ''))
  return {
    pattern: new RegExp(`(?<![\\d.,$])${number}(?=[ -]${unit})`, 'gi'),
    replace: () => plain(after),
    owner,
    token: `${plain(before)} ${suffix}`,
  }
}

/** The input bounds, as the payload builder applies them. */
function clamp(field: DescribedField, value: number): number {
  let safe = value
  if (field.min !== undefined) safe = Math.max(field.min, safe)
  if (field.max !== undefined) safe = Math.min(field.max, safe)
  return safe
}

/** A default as a description may write it: 20, 20.0 or 20.00. */
function numberPattern(value: number): string {
  const text = escapeRegExp(plain(value))
  return Number.isInteger(value) ? `${text}(?:\\.0{1,2})?` : `${text}0?`
}

/** A number without trailing zeros, the way the catalog writes most values. */
function plain(value: number): string {
  return String(Number(value.toFixed(2)))
}

/**
 * The symbol an amount is written with, or null when the suffix is not money.
 * Store credit is written in dollars in the catalog ("$10 of store credit").
 */
function currencySymbol(suffix: string): string | null {
  if (/credit/i.test(suffix)) return '$'
  if (!/^[A-Z]{3}$/.test(suffix)) return null
  try {
    const part = new Intl.NumberFormat('en-US', { style: 'currency', currency: suffix })
      .formatToParts(0)
      .find((p) => p.type === 'currency')
    return part?.value ?? null
  } catch {
    return null
  }
}

/** "programs.affiliate.incentiveArgs.transactionPercent" belongs to "programs.affiliate". */
function ownerOf(path: string): string | null {
  const [section, key] = path.split('.')
  return CONSTRUCT_SECTIONS.includes(section) && key ? `${section}.${key}` : null
}

interface ConstructDescription {
  original: string
  get: () => string
  set: (value: string) => void
}

/** Every construct description in the payload, keyed "section.key". */
function constructDescriptions(payload: Payload): Map<string, ConstructDescription> {
  const found = new Map<string, ConstructDescription>()
  for (const section of CONSTRUCT_SECTIONS) {
    const entries = payload[section]
    if (typeof entries !== 'object' || entries === null) continue
    for (const [key, entry] of Object.entries(entries as Record<string, unknown>)) {
      if (typeof entry !== 'object' || entry === null) continue
      const construct = entry as Record<string, unknown>
      if (typeof construct.description !== 'string') continue
      found.set(`${section}.${key}`, {
        original: construct.description,
        get: () => construct.description as string,
        set: (value) => {
          construct.description = value
        },
      })
    }
  }
  return found
}

/** Replace every match, and fix "a" or "an" before it when the new value needs the other. */
function replaceAll(text: string, rewrite: Rewrite): string {
  const withArticle = new RegExp(`(\\b(?:an?|An?) )?(?:${rewrite.pattern.source})`, rewrite.pattern.flags)
  return text.replace(withArticle, (matched: string, article: string | undefined) => {
    const value = rewrite.replace(article ? matched.slice(article.length) : matched)
    if (!article) return value
    const wanted = startsWithVowelSound(value) ? 'an' : 'a'
    return `${article[0] === 'A' ? `A${wanted.slice(1)}` : wanted} ${value}`
  })
}

/** Whether a written value is read aloud starting with a vowel: 8, 11, 18, 80. */
function startsWithVowelSound(written: string): boolean {
  const digits = written.match(/\d+/)?.[0] ?? ''
  if (digits.startsWith('8')) return true
  return /^1[18]/.test(digits) && digits.length % 3 === 2
}

function countMatches(text: string, pattern: RegExp): number {
  pattern.lastIndex = 0
  return text.match(pattern)?.length ?? 0
}

function escapeRegExp(text: string): string {
  return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}
