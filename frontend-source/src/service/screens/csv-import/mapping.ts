/**
 * Which field each CSV column fills, and the guesses that start the mapping.
 * Each import type lists its own fields. Every type can also skip a column,
 * and a type that keeps custom fields can keep one as a custom field.
 */
import type { ColumnMapping, ImportFieldDefinition } from './types'

export type { ColumnMapping } from './types'

/** The two choices every column has besides a field. */
export const META = 'meta'
export const SKIP = 'skip'
export const META_LABEL = 'Keep as custom field'
export const SKIP_LABEL = "Don't import"

function normalizeHeader(header: string): string {
  return header.toLowerCase().replace(/[^a-z0-9]/g, '')
}

/** The field a header names, or null when it matches none. */
export function suggestField(header: string, fields: ImportFieldDefinition[]): string | null {
  const key = normalizeHeader(header)
  return fields.find((field) => field.synonyms.includes(key))?.id ?? null
}

/**
 * The starting mapping for these headers. Each field goes to the first column
 * that names it, and every other column starts as "Don't import", so the
 * merchant chooses what to keep.
 */
export function suggestMapping(headers: string[], fields: ImportFieldDefinition[]): ColumnMapping[] {
  const taken = new Set<string>()
  return headers.map((header) => {
    const field = suggestField(header, fields)
    if (field && !taken.has(field)) {
      taken.add(field)
      return { field }
    }
    return { field: SKIP }
  })
}

/** A custom field key: lower case letters, digits and underscores, 1 to 64, starting with a letter. */
export const META_KEY_PATTERN = /^[a-z][a-z0-9_]{0,63}$/

export function isValidMetaKey(key: string): boolean {
  return META_KEY_PATTERN.test(key)
}

/** A header as a custom field key: "Old affiliate ID" becomes `old_affiliate_id`. */
export function metaKeyFromHeader(header: string): string {
  let key = header
    .normalize('NFKD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
  if (key === '') key = 'field'
  if (!/^[a-z]/.test(key)) key = `field_${key}`
  return key.slice(0, 64).replace(/_+$/, '')
}

/** The id a mapping is stored under: the field, or `meta:<key>` for a custom field. */
export function fieldId(mapping: ColumnMapping): string {
  return mapping.field === META ? `meta:${mapping.metaKey ?? ''}` : mapping.field
}

/** Reads a stored field id back. Null for one these fields don't know. */
export function parseFieldId(id: string, fields: ImportFieldDefinition[], customFields = true): ColumnMapping | null {
  if (id.startsWith('meta:')) {
    const metaKey = id.slice(5)
    return customFields && isValidMetaKey(metaKey) ? { field: META, metaKey } : null
  }
  return id === SKIP || fields.some((field) => field.id === id) ? { field: id } : null
}

/** The mapping to keep with the import: each header to its field id. */
export function sourceMapping(headers: string[], mapping: ColumnMapping[]): Record<string, string> {
  const kept: Record<string, string> = {}
  headers.forEach((header, index) => {
    kept[header] = fieldId(mapping[index] ?? { field: SKIP })
  })
  return kept
}

/**
 * The mapping an earlier import used, laid over the suggestions: each header
 * it knew takes the field it had. Returns null when it knew none of them.
 */
export function rememberedMapping(
  headers: string[],
  remembered: Record<string, string> | null | undefined,
  fields: ImportFieldDefinition[],
  customFields = true
): ColumnMapping[] | null {
  if (!remembered) return null
  const known = headers.map((header) => {
    const stored = remembered[header]
    return typeof stored === 'string' ? parseFieldId(stored, fields, customFields) : null
  })
  // Only skipped columns in common, such as with an import of another type, isn't a mapping to reuse.
  if (known.every((each) => each === null || each.field === SKIP)) return null

  // A guess for a new header gives way to a field the earlier mapping already gave a column.
  const used = new Set(known.filter((each): each is ColumnMapping => each !== null).map((each) => each.field))
  const suggested = suggestMapping(headers, fields)
  return headers.map((_, index) => {
    const kept = known[index]
    if (kept) return kept
    const guess = suggested[index]
    return guess.field !== SKIP && used.has(guess.field) ? { field: SKIP } : guess
  })
}

/** What stops the mapping going on, if anything. */
export function mappingProblems(headers: string[], mapping: ColumnMapping[], fields: ImportFieldDefinition[]): string[] {
  const problems: string[] = []
  const counts = new Map<string, number>()
  for (const each of mapping) counts.set(each.field, (counts.get(each.field) ?? 0) + 1)

  for (const field of fields) {
    if (field.required && !counts.get(field.id)) {
      problems.push(field.requiredMessage ?? `Choose the column for ${field.label}.`)
    }
  }
  for (const field of fields) {
    if ((counts.get(field.id) ?? 0) > 1) {
      problems.push(`Only one column can be ${field.label}.`)
    }
  }

  const keys = new Map<string, string>()
  mapping.forEach((each, index) => {
    if (each.field !== META) return
    const key = each.metaKey ?? ''
    if (!isValidMetaKey(key)) {
      problems.push(
        `The custom field name for ${headers[index]} must start with a letter and use only lower case letters, digits and underscores, up to 64 characters.`
      )
      return
    }
    const other = keys.get(key)
    if (other !== undefined) {
      problems.push(`${other} and ${headers[index]} both use the custom field name ${key}. Give each its own name.`)
    }
    keys.set(key, headers[index])
  })

  return problems
}

/** The first column a field fills. */
export function columnOf(mapping: ColumnMapping[], field: string): number | undefined {
  const index = mapping.findIndex((each) => each.field === field)
  return index >= 0 ? index : undefined
}

/** The column a problem's field is fixed in: a field id, or `meta:<key>` and `meta.<key>` for a custom field. */
export function columnForFieldId(field: string, mapping: ColumnMapping[]): number | undefined {
  const meta = /^meta[.:](.+)$/.exec(field)
  if (meta) {
    const index = mapping.findIndex((each) => each.field === META && each.metaKey === meta[1])
    return index >= 0 ? index : undefined
  }
  return columnOf(mapping, field)
}
