import type { SaleRuleOption, SaleRuleValues } from '@core/types/sale-rule'
import { api } from './client'

/**
 * The sale rules a program or distributor carries, from the core route every
 * edition ships. Each rule is saved as its own boolean field of the record.
 * See the architecture note on own purchases, section 2.
 */
export const saleRulesApi = {
  /** Every registered rule, in the server's order. */
  list: () => api.get<{ options?: SaleRuleOption[] }>('/programs/sale-rules').then((response) => response.options ?? []),

  /**
   * The rules' ids, read once a page load, since every program and
   * distributor read asks for them. Null when they cannot be listed: a record
   * then loads marked as read without them, the builder shows the load error
   * in place of the boxes, and a save sends none. A failed list is asked
   * again next time.
   */
  ids: (): Promise<string[] | null> => {
    knownIds ??= saleRulesApi.list().then(
      (rules) => rules.map((rule) => rule.id),
      () => {
        knownIds = null
        return null
      },
    )
    return knownIds
  },

  /** Forgets the ids read, so the next read lists them again. */
  forget: () => {
    knownIds = null
  },
}

let knownIds: Promise<string[] | null> | null = null

/** A record's field list with each rule added, comma-separated, as a `fields` query wants it. */
export function withSaleRuleFields(fields: string[], ruleIds: string[] | null): string {
  return [...fields, ...(ruleIds ?? []).filter((id) => !fields.includes(id))].join(',')
}

/** Each rule's value the record carried, by rule id. A field the record did not carry is left out. */
export function saleRuleValuesOf(record: object, ruleIds: string[]): SaleRuleValues {
  const values: SaleRuleValues = {}
  for (const id of ruleIds) {
    const value = (record as Record<string, unknown>)[id]
    if (typeof value === 'boolean') values[id] = value
  }
  return values
}

/**
 * A record with its rules gathered into `saleRules`. A record read without
 * the rules, because they could not be listed or a rule's field did not come
 * back, is marked `saleRulesUnread`, so the builder never shows a default in
 * place of a saved value it does not have.
 */
export function gatherSaleRules<T extends object>(record: T, ruleIds: string[] | null): T & SaleRuleFields {
  if (ruleIds === null) return { ...record, saleRulesUnread: true }
  const saleRules = saleRuleValuesOf(record, ruleIds)
  return Object.keys(saleRules).length === ruleIds.length ? { ...record, saleRules } : { ...record, saleRules, saleRulesUnread: true }
}

/** An input with its rules spread back out as the record's own boolean fields. */
export function spreadSaleRules<T extends { saleRules?: SaleRuleValues }>(input: T): Omit<T, 'saleRules'> & SaleRuleValues {
  const { saleRules, ...rest } = input
  return { ...rest, ...(saleRules ?? {}) } as Omit<T, 'saleRules'> & SaleRuleValues
}

/** The sale-rule fields a builder's values carry. */
export interface SaleRuleFields {
  /** The saved values read, by rule id. Absent on a new record. */
  saleRules?: SaleRuleValues
  /** The record was read without its rules, so they cannot be shown or changed. */
  saleRulesUnread?: boolean
  /** The rules a person changed in the builder. Only these are saved. */
  saleRuleChanges?: SaleRuleValues
}

/** The rules a save sends: only those a person changed, and none when the saved ones were not read. */
export function saleRuleChangesToSend(values: SaleRuleFields): SaleRuleValues | undefined {
  if (values.saleRulesUnread === true || values.saleRuleChanges === undefined) return undefined
  return Object.keys(values.saleRuleChanges).length > 0 ? { ...values.saleRuleChanges } : undefined
}

/**
 * The values a builder starts from after a save. The store reads a record
 * back without its rule fields, so the rules saved are what was saved before
 * with the changes sent on top, and nothing is left to send.
 */
export function keepSavedSaleRules<T extends SaleRuleFields>(next: T, sent: SaleRuleFields): T {
  const { saleRules: _read, saleRulesUnread: _unread, saleRuleChanges: _changes, ...rest } = next
  if (sent.saleRulesUnread === true) return { ...rest, saleRulesUnread: true } as T
  if (sent.saleRules === undefined && sent.saleRuleChanges === undefined) return next
  return { ...rest, saleRules: { ...(sent.saleRules ?? {}), ...(sent.saleRuleChanges ?? {}) } } as T
}

/**
 * How a closed builder card says each rule the app ships is on, in the
 * card's own voice. A rule the app does not know reads as its name.
 */
const SALE_RULE_SUMMARY_SOURCES: Record<string, string> = {
  excludeOwnPurchases: "Leaves out a collaborator's own purchases.",
  excludeOtherCollaboratorsPurchases: 'Leaves out purchases by other collaborators.',
}

/**
 * The sentences of the rules a builder's values have on, in the server's
 * order: each rule as a person changed it, else as saved, else its default.
 * None when the saved rules were not read, since the card cannot know them.
 */
export function saleRuleSentencesOn(values: SaleRuleFields, rules: SaleRuleOption[], translate: (text: string) => string): string[] {
  if (values.saleRulesUnread === true) return []

  return rules
    .filter((rule) => values.saleRuleChanges?.[rule.id] ?? values.saleRules?.[rule.id] ?? rule.default)
    .map((rule) => (SALE_RULE_SUMMARY_SOURCES[rule.id] ? translate(SALE_RULE_SUMMARY_SOURCES[rule.id]) : `${rule.name.replace(/[.]$/, '')}.`))
}
