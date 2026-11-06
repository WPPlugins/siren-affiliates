import type { CollaboratorBinding, CollaboratorDefinition } from '@service/api/recipes'
import type { CsvRow } from '../../csv-import/csv'
import { META, columnForFieldId, columnOf } from '../../csv-import/mapping'
import { rowKey, splitList } from '../../csv-import/rows'
import type { BuildInput, BuiltRecipe, ColumnMapping, RowProblem } from '../../csv-import/types'

export { lineOfKey, rowKey, splitList } from '../../csv-import/rows'
export type { BuiltRecipe, RowProblem } from '../../csv-import/types'

/** A record a name in the file can point to. */
export interface NamedRecord {
  id: number
  name: string
}

/** The org's programs, distributors and groups, to turn names into ids. */
export interface ImportLists {
  programs: NamedRecord[]
  distributors: NamedRecord[]
  groups: NamedRecord[]
}

/** What everyone in the file gets, chosen once for the whole import. */
export interface ImportChoices {
  programIds: number[]
  distributorIds: number[]
  groupIds: number[]
  /** Add them as collaborators now, or invite them and add them when they accept. */
  mode: 'direct' | 'invite'
  /** Their status now when added directly, or once they accept an invitation. */
  status: 'active' | 'pending'
  /** Added directly: also email them a link to set up their account. Invitations always email. */
  sendEmail: boolean
  /** The merchant's own words for the email. Empty keeps Siren's wording. */
  message: string
  /** People already in Siren, matched by email. */
  onExisting: 'update' | 'skip'
}

export const DEFAULT_CHOICES: ImportChoices = {
  programIds: [],
  distributorIds: [],
  groupIds: [],
  mode: 'direct',
  status: 'active',
  sendEmail: false,
  message: '',
  onExisting: 'update',
}

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

/** The longest custom field value the server keeps. */
export const MAX_META_VALUE_LENGTH = 1000
/** The longest referral code the server keeps. */
export const MAX_REFERRAL_CODE_LENGTH = 255
/** The characters a referral code may use, as the server checks them, so it works in a link. */
export const REFERRAL_CODE_PATTERN = /^[\p{L}\p{N}_.~-]+$/u

const KIND_WORDS: Record<'programs' | 'distributors' | 'groups', string> = {
  programs: 'program',
  distributors: 'distributor',
  groups: 'group',
}

const TARGET_TYPES: Record<'programs' | 'distributors' | 'groups', CollaboratorBinding['targetType']> = {
  programs: 'program',
  distributors: 'distributor',
  groups: 'collaboratorGroup',
}

/**
 * Turns the file into a collaborators recipe, one entry per row keyed by its
 * spreadsheet line. Names of programs, distributors and groups become ids from
 * the org's lists, joined with the ones picked for everyone. A row with a
 * problem stays out of the recipe, and its problems come back by row key, so
 * the screen can show them where the merchant fixes them.
 */
export function buildCollaboratorRecipe({
  fileName,
  rows,
  mapping,
  choices,
  lookups: lists,
  emailsAllowed = true,
}: BuildInput<ImportChoices, ImportLists>): BuiltRecipe {
  const cell = (row: CsvRow, field: string) => {
    const column = columnOf(mapping, field)
    return column === undefined ? '' : (row.cells[column] ?? '').trim()
  }
  const byName = {
    programs: new Map(lists.programs.map((each) => [each.name.trim().toLowerCase(), each.id])),
    distributors: new Map(lists.distributors.map((each) => [each.name.trim().toLowerCase(), each.id])),
    groups: new Map(lists.groups.map((each) => [each.name.trim().toLowerCase(), each.id])),
  }

  const emailLines = new Map<string, number>()
  const codeLines = new Map<string, number>()
  const rowProblems: Record<string, RowProblem[]> = {}
  const collaborators: Record<string, CollaboratorDefinition> = {}
  const keys: string[] = []
  const sendsEmail = emailsAllowed && (choices.mode === 'invite' || choices.sendEmail)
  const message = choices.message.trim()

  for (const row of rows) {
    const key = rowKey(row.line)
    const problems: RowProblem[] = []
    const problem = (field: string, text: string, column = columnOf(mapping, field)) =>
      problems.push(column === undefined ? { field, message: text } : { field, message: text, column })

    const email = cell(row, 'email')
    if (email === '') {
      problem('email', 'Add an email address.')
    } else if (!EMAIL_PATTERN.test(email)) {
      problem('email', `${email} is not an email address.`)
    } else {
      const earlier = emailLines.get(email.toLowerCase())
      if (earlier !== undefined) problem('email', `Row ${earlier} has this email address too. Drop one of them.`)
      else emailLines.set(email.toLowerCase(), row.line)
    }

    let status = choices.status
    const statusCell = cell(row, 'status').toLowerCase()
    if (statusCell === 'active' || statusCell === 'pending') {
      status = statusCell
    } else if (statusCell !== '') {
      problem('status', `Status must be active or pending, not ${cell(row, 'status')}.`)
    }

    const referralCode = cell(row, 'referralCode')
    if (referralCode !== '') {
      if ([...referralCode].length > MAX_REFERRAL_CODE_LENGTH) {
        problem('referralCode', `A referral code can be up to ${MAX_REFERRAL_CODE_LENGTH} characters.`)
      } else if (!REFERRAL_CODE_PATTERN.test(referralCode)) {
        problem('referralCode', `${referralCode} can only use letters, numbers, dashes, underscores, dots and tildes, so it would not work in a link.`)
      } else {
        const earlier = codeLines.get(referralCode.toLowerCase())
        if (earlier !== undefined) problem('referralCode', `Row ${earlier} uses the referral code ${referralCode} too. Each person needs their own.`)
        else codeLines.set(referralCode.toLowerCase(), row.line)
      }
    }

    const bindings: CollaboratorBinding[] = []
    const chosen: Record<'programs' | 'distributors' | 'groups', number[]> = {
      programs: choices.programIds,
      distributors: choices.distributorIds,
      groups: choices.groupIds,
    }
    for (const kind of ['programs', 'distributors', 'groups'] as const) {
      const ids = [...chosen[kind]]
      for (const name of splitList(cell(row, kind))) {
        const id = byName[kind].get(name.toLowerCase())
        if (id === undefined) problem(kind, `There is no ${KIND_WORDS[kind]} named ${name}.`)
        else ids.push(id)
      }
      for (const id of [...new Set(ids)]) bindings.push({ targetType: TARGET_TYPES[kind], targetId: id })
    }

    const meta: Record<string, string> = {}
    mapping.forEach((each, column) => {
      if (each.field !== META || !each.metaKey) return
      const value = (row.cells[column] ?? '').trim()
      if (value === '') return
      if (value.length > MAX_META_VALUE_LENGTH) {
        problem(`meta:${each.metaKey}`, `This value is longer than ${MAX_META_VALUE_LENGTH.toLocaleString()} characters.`, column)
        return
      }
      meta[each.metaKey] = value
    })

    if (problems.length > 0) {
      rowProblems[key] = problems
      continue
    }

    const fullName = cell(row, 'fullName') || [cell(row, 'firstName'), cell(row, 'lastName')].filter(Boolean).join(' ')
    const coupons = splitList(cell(row, 'coupons')).map((code) => ({ code }))

    const entry: CollaboratorDefinition = {
      email,
      status: sendsEmail && choices.mode === 'invite' ? 'invited' : status,
      onExisting: choices.onExisting,
    }
    if (fullName !== '') entry.fullName = fullName
    if (referralCode !== '') entry.referralCode = referralCode
    if (coupons.length > 0) entry.coupons = coupons
    if (bindings.length > 0) entry.bindings = bindings
    if (Object.keys(meta).length > 0) entry.meta = meta
    if (sendsEmail) {
      // Always with statusOnAccept: an empty object would reach the server as a list and fail its schema.
      entry.invitation = { statusOnAccept: status, ...(message !== '' ? { message } : {}) }
    }

    collaborators[key] = entry
    keys.push(key)
  }

  return {
    recipe: {
      version: 1,
      name: `Collaborators from ${fileName}`,
      description: 'Imported from a CSV file.',
      collaborators,
    },
    rowProblems,
    keys,
  }
}

/** Server field names that mean a collaborator field, beyond the field ids themselves. */
const FIELD_ALIASES: Record<string, string[]> = {
  fullName: ['fullName', 'firstName', 'lastName'],
  name: ['fullName', 'firstName', 'lastName'],
  coupon: ['coupons'],
  program: ['programs'],
  distributor: ['distributors'],
  group: ['groups'],
  collaboratorGroup: ['groups'],
}

/**
 * The column a problem's field is fixed in, for problems the server finds.
 * Unknown fields have none, and the screen shows just the message.
 */
export function columnForField(field: string, mapping: ColumnMapping[]): number | undefined {
  for (const wanted of FIELD_ALIASES[field] ?? []) {
    const column = columnOf(mapping, wanted)
    if (column !== undefined) return column
  }
  return columnForFieldId(field, mapping)
}
