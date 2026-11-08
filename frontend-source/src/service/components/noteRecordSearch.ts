import { api, ApiRequestError } from '@service/api/client'
import { HANDWRITTEN_NOTE_TYPES } from '@core/types/note'
import { formatMoney } from '@core/utils/currency'
import type { CurrencyDefinition } from '@core/utils/currency'
import type { TokenPickerItem } from '@service/components/TokenPicker'
import { useRegistryStore } from '@service/stores/registries'

export type NoteRecordType = (typeof HANDWRITTEN_NOTE_TYPES)[number]

/** One row of the record picker: a record, or a type to narrow the search to. */
export interface NoteRecordItem extends TokenPickerItem {
  /** The smaller line under the row's name. */
  hint: string
  /** What the box shows once this record is linked. Only the record's id is stored. */
  mention?: string
  /** On a type's row: the word to fill in after the brace. */
  typedAs?: string
}

/** What a search found, and what to say about it. */
export interface RecordSearchResult {
  items: NoteRecordItem[]
  /** What the picker says when it has no rows. */
  emptyText: string
  /** A quiet line under the rows. */
  status?: string
  /** Whether part of the search could not be read. */
  failed: boolean
}

type Row = Record<string, unknown> & { id: number }

interface RecordTypeConfig {
  /** What the picker calls one of them. */
  label: string
  /** What the picker calls a group of them. */
  plural: string
  /** The word typed after the brace to search this type. */
  word: string
  endpoint: string
  /** The only fields read, so a search costs as little as the list allows. */
  fields: string
  /** The column the list's `s` searches a name in. A type without one is found by its ID. */
  nameColumn?: string
  /** Whether the list filters on `?id=`. A list that does not ignores the filter and answers with every row. */
  listFiltersById: boolean
  /** The column a short list of recent rows sorts by. Each list allows only its stored columns. */
  recentBy: 'dateModified' | 'dateCreated'
  /** The most useful name the row's own fields give, or nothing. */
  name: (row: Row, money: MoneyText) => string | undefined
}

type MoneyText = (amount: unknown, code: unknown) => string

const text = (value: unknown): string | undefined => (typeof value === 'string' && value.trim() !== '' ? value.trim() : undefined)

const joined = (...parts: Array<string | undefined>): string | undefined => parts.filter(Boolean).join(', ') || undefined

const who = (row: Row): string | undefined => joined(text(row.collaboratorName), text(row.programName))

/**
 * Every type a note can name, in the order the picker lists them. What each
 * one's list API can do was read from its controller: only collaborators and
 * programs search by name. The lists for conversions and transactions take an
 * `s` and ignore it, so asking them for a name would offer every row.
 */
const RECORD_TYPES: Record<NoteRecordType, RecordTypeConfig> = {
  collaborator: {
    label: 'Collaborator',
    plural: 'Collaborators',
    word: 'collaborator',
    endpoint: '/collaborators',
    fields: 'id,fullName,nickname',
    nameColumn: 'fullName',
    listFiltersById: true,
    recentBy: 'dateModified',
    name: (row) => text(row.fullName) ?? text(row.nickname),
  },
  program: {
    label: 'Program',
    plural: 'Programs',
    word: 'program',
    endpoint: '/programs',
    fields: 'id,name',
    nameColumn: 'name',
    listFiltersById: false,
    recentBy: 'dateModified',
    name: (row) => text(row.name),
  },
  obligation: {
    label: 'Reward',
    plural: 'Rewards',
    word: 'reward',
    endpoint: '/obligations',
    fields: 'id,collaboratorName',
    listFiltersById: true,
    recentBy: 'dateCreated',
    name: (row) => (text(row.collaboratorName) ? `Reward for ${text(row.collaboratorName)}` : undefined),
  },
  conversion: {
    label: 'Conversion',
    plural: 'Conversions',
    word: 'conversion',
    endpoint: '/conversions',
    fields: 'id,collaboratorName,programName',
    listFiltersById: false,
    recentBy: 'dateCreated',
    name: who,
  },
  engagement: {
    label: 'Engagement',
    plural: 'Engagements',
    word: 'engagement',
    endpoint: '/engagements',
    fields: 'id,collaboratorName,programName',
    listFiltersById: false,
    recentBy: 'dateModified',
    name: who,
  },
  transaction: {
    label: 'Transaction',
    plural: 'Transactions',
    word: 'transaction',
    endpoint: '/transactions',
    fields: 'id,totalsByCurrency',
    listFiltersById: false,
    recentBy: 'dateCreated',
    // Each currency reads on its own. Nothing is added or converted.
    name: (row, money) =>
      joined(...Object.entries((row.totalsByCurrency ?? {}) as Record<string, unknown>).map(([code, amount]) => money(amount, code) || undefined)),
  },
  fulfillment: {
    label: 'Fulfillment',
    plural: 'Fulfillments',
    word: 'fulfillment',
    endpoint: '/fulfillments',
    fields: 'id,payoutCount,totalValue,currency',
    listFiltersById: false,
    recentBy: 'dateCreated',
    name: (row, money) =>
      joined(
        typeof row.payoutCount === 'number' ? `${row.payoutCount} ${row.payoutCount === 1 ? 'payout' : 'payouts'}` : undefined,
        money(row.totalValue, row.currency) || undefined,
      ),
  },
  payout: {
    label: 'Payout',
    plural: 'Payouts',
    word: 'payout',
    endpoint: '/payouts',
    fields: 'id,collaboratorName,value,currency',
    listFiltersById: true,
    recentBy: 'dateCreated',
    name: (row, money) => joined(text(row.collaboratorName), money(row.value, row.currency) || undefined),
  },
  opportunity: {
    label: 'Opportunity',
    plural: 'Opportunities',
    word: 'opportunity',
    endpoint: '/opportunities',
    fields: 'id,displayLabel',
    listFiltersById: false,
    recentBy: 'dateModified',
    name: (row) => text(row.displayLabel),
  },
}

const TYPES_IN_ORDER: NoteRecordType[] = ['collaborator', 'program', 'obligation', 'conversion', 'engagement', 'transaction', 'fulfillment', 'payout', 'opportunity']

const NAMED_TYPES = TYPES_IN_ORDER.filter((type) => RECORD_TYPES[type].nameColumn)

/** How many records of a type the picker lists when every named type is searched. */
const ACROSS_TYPES_LIMIT = 5

/** How many records the picker lists when the search is for one type. */
const ONE_TYPE_LIMIT = 8

const GROUP_BY_ID = 'By ID'
const GROUP_TYPES = 'Narrow by type'
const FAILED_ALL = 'The search did not work. Keep typing to try again.'
const FAILED_SOME = 'Some records could not be searched.'

const ID = /^[1-9][0-9]{0,17}$/

/** The longest text in a brace the picker still treats as a search. */
const MAX_QUERY_LENGTH = 60

function isRecordId(word: string): boolean {
  return ID.test(word) && Number.isSafeInteger(Number(word))
}

/** A note token's name for a word typed after a brace, in any case, or null when it is no type. */
export function recordTypeNamed(word: string): NoteRecordType | null {
  const lower = word.toLowerCase()

  return TYPES_IN_ORDER.find((type) => type === lower || RECORD_TYPES[type].word === lower) ?? null
}

/** The name a record shows by in the box when nothing names it, such as `Payout #5`. */
export function recordLabel(type: string, id: number | string): string {
  return `${RECORD_TYPES[type as NoteRecordType]?.label ?? type} #${id}`
}

/**
 * Whether the text after a brace can still be a search. A closed brace, a
 * second brace, a space straight after the brace, or a whole line of text is
 * someone writing, not looking for a record.
 */
export function isRecordQuery(query: string): boolean {
  return query.length <= MAX_QUERY_LENGTH && !/[{}]/.test(query) && !/^\s/.test(query)
}

type ParsedQuery = { kind: 'types' } | { kind: 'any'; word: string } | { kind: 'one'; type: NoteRecordType; word: string }

function parseQuery(query: string): ParsedQuery {
  const typed = query.trim()

  if (typed === '') return { kind: 'types' }

  const scoped = /^([a-zA-Z_]+):(.*)$/.exec(typed)
  const type = scoped ? recordTypeNamed(scoped[1]) : null

  return scoped && type ? { kind: 'one', type, word: scoped[2].trim() } : { kind: 'any', word: typed }
}

function typeRow(type: NoteRecordType): NoteRecordItem {
  const config = RECORD_TYPES[type]

  return {
    key: `type:${type}`,
    label: config.label,
    group: GROUP_TYPES,
    hint: config.nameColumn ? 'By name or ID' : 'By ID',
    typedAs: config.word,
  }
}

/** The type rows a word could be the start of. */
export function typeRowsFor(query: string): NoteRecordItem[] {
  const parsed = parseQuery(query)

  if (parsed.kind === 'types') return TYPES_IN_ORDER.map(typeRow)
  if (parsed.kind !== 'any') return []

  const word = parsed.word.toLowerCase()

  return TYPES_IN_ORDER.filter((type) => type.startsWith(word) || RECORD_TYPES[type].word.startsWith(word)).map(typeRow)
}

/** What the picker shows for a query that needs no request, or null when one does. */
export function localRecordResult(query: string): RecordSearchResult | null {
  const parsed = parseQuery(query)

  if (parsed.kind === 'types') {
    return { items: typeRowsFor(query), emptyText: '', failed: false }
  }

  if (parsed.kind === 'one' && parsed.word !== '' && !isRecordId(parsed.word) && !RECORD_TYPES[parsed.type].nameColumn) {
    return { items: [], emptyText: `${RECORD_TYPES[parsed.type].plural} are found by ID. Type a number.`, failed: false }
  }

  return null
}

const moneyText: MoneyText = (amount, code) => {
  if (typeof amount !== 'number' && typeof amount !== 'string') return ''

  return formatMoney(amount, typeof code === 'string' ? code : undefined, {
    definitions: useRegistryStore.getState().currencies as ReadonlyArray<CurrencyDefinition>,
    fallback: '',
  })
}

function recordRow(type: NoteRecordType, row: Row, group: string, hint: string): NoteRecordItem {
  const config = RECORD_TYPES[type]
  const fallback = recordLabel(type, row.id)

  return {
    key: `${type}:${row.id}`,
    label: config.name(row, moneyText) ?? fallback,
    group,
    hint,
    // A record with a name of its own shows by it, as it does once the note
    // is saved. The rest show by their type and ID, because that is what the
    // saved note calls them.
    mention: config.nameColumn ? (config.name(row, moneyText) ?? fallback) : fallback,
  }
}

interface ListPage {
  items?: Row[]
}

/** The record with this ID, or null when a list that filters by ID has none. A record route answers 404 instead. */
async function readById(type: NoteRecordType, id: string): Promise<Row | null> {
  const config = RECORD_TYPES[type]

  if (config.listFiltersById) {
    const page = await api.get<ListPage>(config.endpoint, { id, number: 1, fields: config.fields })

    return page?.items?.[0] ?? null
  }

  const row = await api.get<Row | null>(`${config.endpoint}/${id}`, { fields: config.fields })

  return row && typeof row.id === 'number' ? row : null
}

/** Whether a failed read only means this member has nothing here to see. */
function isNothingToSee(error: unknown): boolean {
  return error instanceof ApiRequestError && (error.status === 403 || error.status === 404)
}

/** How well a name fits the word: the lower the number, the closer. */
function closeness(label: string, word: string): number {
  const name = label.toLowerCase()
  const looked = word.toLowerCase()

  if (name === looked) return 0
  if (name.startsWith(looked)) return 1
  if (name.split(/\s+/).some((part) => part.startsWith(looked))) return 2

  return 3
}

async function readByName(type: NoteRecordType, word: string, limit: number): Promise<NoteRecordItem[]> {
  const config = RECORD_TYPES[type]
  const page = await api.get<ListPage>(config.endpoint, {
    s: word,
    number: limit,
    orderBy: config.nameColumn,
    order: 'asc',
    fields: config.fields,
  })

  return (page?.items ?? [])
    .map((row) => recordRow(type, row, config.plural, `ID ${row.id}`))
    .sort((one, other) => closeness(one.label, word) - closeness(other.label, word))
}

async function readRecent(type: NoteRecordType): Promise<NoteRecordItem[]> {
  const config = RECORD_TYPES[type]
  const page = await api.get<ListPage>(config.endpoint, {
    number: ACROSS_TYPES_LIMIT,
    orderBy: config.recentBy,
    order: 'desc',
    fields: config.fields,
  })
  const group = config.recentBy === 'dateModified' ? 'Recently changed' : 'Newest'

  return (page?.items ?? []).map((row) => recordRow(type, row, group, `ID ${row.id}`))
}

async function idRow(type: NoteRecordType, id: string, hint: string): Promise<NoteRecordItem[]> {
  const row = await readById(type, id)

  return row ? [recordRow(type, row, GROUP_BY_ID, hint)] : []
}

/** The record a token typed by hand names, or null when there is none to link. */
export async function findRecordById(type: NoteRecordType, id: string): Promise<NoteRecordItem | null> {
  if (!isRecordId(id)) return null

  try {
    const row = await readById(type, id)

    return row ? recordRow(type, row, GROUP_BY_ID, `ID ${row.id}`) : null
  } catch {
    return null
  }
}

/** Runs each read on its own, so one failure keeps what the others found. */
async function collect(reads: Array<Promise<NoteRecordItem[]>>): Promise<{ rows: NoteRecordItem[][]; failures: number }> {
  const settled = await Promise.allSettled(reads)
  const rows: NoteRecordItem[][] = []
  let failures = 0

  for (const read of settled) {
    if (read.status === 'fulfilled') {
      rows.push(read.value)
    } else if (!isNothingToSee(read.reason)) {
      failures += 1
    }
  }

  return { rows, failures }
}

function once(rows: NoteRecordItem[]): NoteRecordItem[] {
  const seen = new Set<string>()

  return rows.filter((row) => !seen.has(row.key) && Boolean(seen.add(row.key)))
}

function finish(items: NoteRecordItem[], failures: number, emptyText: string): RecordSearchResult {
  const failed = failures > 0

  return {
    items,
    failed,
    emptyText: failed ? FAILED_ALL : emptyText,
    ...(failed && items.length > 0 ? { status: FAILED_SOME } : {}),
  }
}

/**
 * The records the text after a brace can mean, as far as the member may see.
 * It never throws: what could not be read is reported in the result. Every
 * read is the member's own list or record route, so the permissions are the
 * ones those routes apply. Only a record's ID goes in the note.
 */
export async function searchRecords(query: string): Promise<RecordSearchResult> {
  const local = localRecordResult(query)

  if (local) return local

  const parsed = parseQuery(query)

  if (parsed.kind === 'types') return { items: [], emptyText: '', failed: false }

  if (parsed.kind === 'one') {
    return searchOneType(parsed.type, parsed.word)
  }

  const { word } = parsed
  const isId = isRecordId(word)

  const [byId, byName] = await Promise.all([
    collect(isId ? TYPES_IN_ORDER.map((type) => idRow(type, word, `${RECORD_TYPES[type].label}, ID ${word}`)) : []),
    collect(NAMED_TYPES.map((type) => readByName(type, word, ACROSS_TYPES_LIMIT))),
  ])

  // The type whose best name fits the word closest comes first. Ties keep the
  // picker's order.
  const best = (rows: NoteRecordItem[]) => Math.min(...rows.map((row) => closeness(row.label, word)), 4)
  const named = [...byName.rows].sort((one, other) => best(one) - best(other)).flat()

  return finish(
    once([...byId.rows.flat(), ...named, ...typeRowsFor(query)]),
    byId.failures + byName.failures,
    isId ? `No record has ID ${word}.` : "No record matches. Type a name, or a record's ID.",
  )
}

async function searchOneType(type: NoteRecordType, word: string): Promise<RecordSearchResult> {
  const config = RECORD_TYPES[type]

  if (word === '') {
    const { rows, failures } = await collect([readRecent(type)])

    return finish(rows.flat(), failures, `No ${config.plural.toLowerCase()} yet.`)
  }

  const isId = isRecordId(word)
  const reads: Array<Promise<NoteRecordItem[]>> = []

  if (isId) reads.push(idRow(type, word, `ID ${word}`))
  if (config.nameColumn) reads.push(readByName(type, word, ONE_TYPE_LIMIT))

  const { rows, failures } = await collect(reads)

  return finish(
    once(rows.flat()),
    failures,
    isId && !config.nameColumn ? `No ${config.label.toLowerCase()} has ID ${word}.` : `No ${config.label.toLowerCase()} matches.`,
  )
}
