import { fill, namesList } from '@service/i18n/text'
import type { ProgramSectionKey } from '@service/components/editor/programSectionList'
import type { EditorTranslation } from '@service/components/editor/types'
import type { ProgramEditorValues } from './programEditorValues'
import type { SaleRuleFields } from '@service/api/sale-rules'
import type { CollaboratorGroupChoice, CollaboratorGroupCopyState } from '@service/components/collaborator-groups/CollaboratorGroupFieldSlot'
import type { CollaboratorGroup } from '@core/types/collaborator-group'

export { programSections } from '@service/components/editor/programSectionList'
export type { ProgramSectionKey } from '@service/components/editor/programSectionList'

/** Names and words the summaries need that the values hold only as ids. Each one returns text already in the site's language. */
export interface ProgramSummaryLookups {
  /** "US dollars" for `USD`. */
  currencyName: (code: string) => string
  /** "a visit through a referral link" for `referredSiteVisit`. Lower case, it sits mid-sentence. */
  engagementPhrase: (type: string) => string
  programGroupName: (id: number) => string | null
  /**
   * The bound group. `structureName` reads mid-sentence with its article,
   * such as "a linear chain group".
   */
  collaboratorGroup: (id: number) => { name: string; structureName: string; memberCount: number } | null
  collaboratorName: (id: number) => string
  /** "$10.00" for 1000 in USD. */
  formatAmount: (amount: number, units: string) => string
  /** The plain sentence for a customer filter or an after-sale action, such as "Skips customers someone already referred." */
  ruleSentence: (kind: 'engagementFilter' | 'postConversionAction', id: string) => string
  /**
   * The sentences of the sale rules these values have on, such as "Leaves
   * out a collaborator's own purchases." Absent, the cards name none.
   */
  saleRulesOn?: (values: SaleRuleFields) => string[]
  /** The plain title of an attribution choice, such as "The most recent one" for `newestBindingWins`. */
  resolverTitle: (type: string) => string
  /** Where it runs: null on WordPress, which has no properties, 'all', or the chosen properties' names. */
  runsOn: null | 'all' | string[]
}

export interface CollaboratorGroupSummaryState {
  choice?: CollaboratorGroupChoice
  copy?: CollaboratorGroupCopyState | null
  saved?: CollaboratorGroup | null
}

/**
 * The plain sentences a closed card shows. Every sentence is one translated
 * template, filled after translating: `fill(i18n.translate(template),
 * values)`, or `fill(i18n.translatePlural(singular, plural, count), values)`
 * where a count changes the words. A list of names joins with `namesList`
 * from the shared text helpers, which translates "{names} and {last}". The
 * sentences of one card join with a space. The templates, with the examples
 * `programSections.test.ts` checks:
 *
 * - basics:
 *   1. The program's name, ending in translate('{name}.') unless it already ends in a period, question mark or exclamation mark.
 *   2. translate('{status}, paid in {currency}.') with status
 *      translate('Active'), translate('Inactive') or translate('Draft').
 *   3. translate('Rewards {types}.') with the list of translate('first
 *      sales') for sale, translate('renewals') for renewal and
 *      translate('leads') for lead.
 *   4. With a group: translate('In {group}, on every property.'),
 *      translate('In {group}, on {properties}.') or, on WordPress,
 *      translate('In {group}.'). With no group: translate('On every
 *      property.') or translate('On {properties}.'), and on WordPress
 *      nothing.
 *   "Spring Partner Program. Active, paid in US dollars. Rewards first sales
 *   and renewals. In Standard Referrals Group, on every property."
 * - who:
 *   - translatePlural('{count} collaborator you picked: {names}.',
 *     '{count} collaborators you picked: {names}.', count). `names` holds
 *     three names at most. Past three it is translatePlural('{names} and
 *     {count} more', '{names} and {count} more', rest), with the three names
 *     joined by ", ". "8 collaborators you picked: Maya Okafor, Theo
 *     Lindqvist, Priya Raman and 5 more."
 *   - translatePlural('Members of {group}, {structure} with {count}
 *     member.', 'Members of {group}, {structure} with {count} members.',
 *     memberCount). "Members of Affiliate Chain, a linear chain group with
 *     24 members."
 *   - translate('No one yet.') when no one can earn.
 *   The editor passes values whose `earners` went through
 *   `withStagedEarners`, so staged picks count.
 * - links:
 *   1. Each enabled engagement type as translatePlural('{type}, {points}
 *      point', '{type}, {points} points', points). Two or more join as
 *      translate('{items}, or {last}'), the earlier items joined by ", ".
 *      The sentence is translate('{ways}.') with its first letter in
 *      capitals.
 *   2. translatePlural('A customer stays linked for {count} day.', 'A
 *      customer stays linked for {count} days.', days), or translate('A
 *      customer stays linked with no time limit.') when nothing expires.
 *   With none enabled the card reads translate('Nothing links a customer
 *   yet.') alone. "A visit through a referral link, 10 points, or a coupon
 *   code, 25 points. A customer stays linked for 30 days." In this card
 *   "linked" means only the tie between a customer and a collaborator, so
 *   the expiry never reads as a referral link's lifetime.
 * - rules: the customer filters' sentences, then translate('Approves
 *   completed sales automatically.') when auto-approve is on, then the
 *   after-sale actions' sentences. With none set, it reads translate('No
 *   extra rules.').
 * - credit: translate('{title}.') with the attribution choice's title, "The
 *   most recent one."
 * - sale:
 *   1. What counts: translate('Products that match') when any line item
 *      filter is set, else translate('Products'). While discounts are
 *      included this becomes translate('{products}, after discounts'). The
 *      sentence ends with ".".
 *   2. The parts: each of translate('shipping'), translate('fees') and
 *      translate('taxes') that is included goes in translate('{parts} count
 *      too.'), and each that is not goes in translate("{parts} don't
 *      count."), counted parts first, each sentence starting with a capital.
 *   "Products that match, after discounts. Shipping, fees and taxes don't
 *   count."
 * - earn: translate('{percent}% of each sale.'), translate('{amount} for each
 *   sale.'), translate('{amount} for each product sold.'), translate('{amount}
 *   for each lead.'), or translate('Not set yet.').
 */
export function programSectionSummary(
  key: ProgramSectionKey,
  values: ProgramEditorValues,
  lookups: ProgramSummaryLookups,
  i18n: EditorTranslation,
  collaboratorGroup?: CollaboratorGroupSummaryState,
): string {
  switch (key) {
    case 'basics':
      return basicsSummary(values, lookups, i18n)
    case 'who':
      return whoSummary(values, lookups, i18n, collaboratorGroup)
    case 'links':
      return linksSummary(values, lookups, i18n)
    case 'rules':
      return rulesSummary(values, lookups, i18n)
    case 'credit':
      return fill(i18n.translate('{title}.'), { title: lookups.resolverTitle(values.incentiveResolverType) })
    case 'sale':
      return saleSummary(values, i18n)
    case 'earn':
      return earnSummary(values, lookups, i18n)
  }
}

function capitalized(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1)
}

function basicsSummary(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): string {
  const { translate } = i18n
  const sentences: string[] = []

  if (values.name !== '') sentences.push(/[.!?]$/.test(values.name) ? values.name : fill(translate('{name}.'), { name: values.name }))

  const statuses: Record<string, string> = { active: translate('Active'), inactive: translate('Inactive'), draft: translate('Draft') }
  sentences.push(fill(translate('{status}, paid in {currency}.'), { status: statuses[values.status] ?? values.status, currency: lookups.currencyName(values.units) }))

  const conversions = values.incentiveConfig.activeConversionTypes ?? []
  const pays: string[] = []
  if (conversions.includes('sale')) pays.push(translate('first sales'))
  if (conversions.includes('renewal')) pays.push(translate('renewals'))
  if (conversions.includes('lead')) pays.push(translate('leads'))
  if (pays.length > 0) sentences.push(fill(translate('Rewards {types}.'), { types: namesList(pays, translate) }))

  const group = values.programGroupId === null ? null : lookups.programGroupName(values.programGroupId)
  const properties = Array.isArray(lookups.runsOn) ? namesList(lookups.runsOn, translate) : ''
  if (group !== null) {
    if (lookups.runsOn === null) sentences.push(fill(translate('In {group}.'), { group }))
    else if (lookups.runsOn === 'all') sentences.push(fill(translate('In {group}, on every property.'), { group }))
    else sentences.push(fill(translate('In {group}, on {properties}.'), { group, properties }))
  } else if (lookups.runsOn === 'all') {
    sentences.push(translate('On every property.'))
  } else if (lookups.runsOn !== null) {
    sentences.push(fill(translate('On {properties}.'), { properties }))
  }

  return sentences.join(' ')
}

function draftStructureName(structure: string, translate: EditorTranslation['translate']): string {
  if (structure === 'flat') return translate('a group with no order')
  if (structure === 'linearChain') return translate('a linear chain group')
  if (structure === 'parentChild') return translate('a tree group')
  return structure
}

function whoSummary(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation, state?: CollaboratorGroupSummaryState): string {
  const { translate, translatePlural } = i18n
  const { earners } = values

  const choice = state?.choice
  const copy = state?.copy
  if (copy?.status === 'running' || copy?.status === 'bound') {
    const source = lookups.collaboratorGroup(copy.originalGroupId)
    const count = copy.memberCount ?? copy.group?.memberCount ?? source?.memberCount ?? copy.total
    return fill(translatePlural('Members of {group}, {structure} with {count} member.', 'Members of {group}, {structure} with {count} members.', count), {
      group: copy.copyName,
      structure: source?.structureName ?? translate('a collaborator group'),
      count,
    })
  }
  if (choice?.kind === 'new' || choice?.kind === 'change') {
    const count = choice.draft.members.length
    return fill(translatePlural('Members of {group}, {structure} with {count} member.', 'Members of {group}, {structure} with {count} members.', count), {
      group: choice.name,
      structure: draftStructureName(choice.draft.structure, translate),
      count,
    })
  }
  if (state?.saved && earners.mode === 'group' && earners.collaboratorGroupId === state.saved.id) {
    const count = state.saved.memberCount ?? 0
    return fill(translatePlural('Members of {group}, {structure} with {count} member.', 'Members of {group}, {structure} with {count} members.', count), {
      group: state.saved.name,
      structure: draftStructureName(state.saved.structure, translate),
      count,
    })
  }

  if (earners.mode === 'group' && earners.collaboratorGroupId !== null) {
    const group = lookups.collaboratorGroup(earners.collaboratorGroupId)
    if (group !== null) {
      const template = translatePlural(
        'Members of {group}, {structure} with {count} member.',
        'Members of {group}, {structure} with {count} members.',
        group.memberCount,
      )
      return fill(template, { group: group.name, structure: group.structureName, count: group.memberCount })
    }
  }

  const ids = earners.mode === 'direct' ? earners.collaboratorIds : []
  if (ids.length === 0) return translate('No one yet.')

  const shown = ids.slice(0, 3).map((id) => lookups.collaboratorName(id))
  const rest = ids.length - shown.length
  const names =
    rest > 0
      ? fill(translatePlural('{names} and {count} more', '{names} and {count} more', rest), { names: shown.join(', '), count: rest })
      : shown.join(', ')
  const template = translatePlural('{count} collaborator you picked: {names}.', '{count} collaborators you picked: {names}.', ids.length)

  return fill(template, { count: ids.length, names })
}

function linksSummary(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): string {
  const { translate, translatePlural } = i18n
  const items: string[] = []

  for (const [type, entry] of Object.entries(values.engagementTypes)) {
    if (!entry.enabled) continue
    const points = Number(entry.calculationArgs.value) || 0
    items.push(fill(translatePlural('{type}, {points} point', '{type}, {points} points', points), { type: lookups.engagementPhrase(type), points }))
  }

  if (items.length === 0) return translate('Nothing links a customer yet.')

  const ways =
    items.length === 1 ? items[0] : fill(translate('{items}, or {last}'), { items: items.slice(0, -1).join(', '), last: items[items.length - 1] })
  const days = values.expirationDays
  const expiry =
    days !== null && days > 0
      ? fill(translatePlural('A customer stays linked for {count} day.', 'A customer stays linked for {count} days.', days), { count: days })
      : translate('A customer stays linked with no time limit.')

  return [fill(translate('{ways}.'), { ways: capitalized(ways) }), expiry].join(' ')
}

/**
 * The sentence for one half of the rules card, as the wizard's Review lists
 * its "Before a sale" and "After a sale" steps.
 *
 * - before: the sale rules that are on, then the customer filters' sentences,
 *   or translate('No rules before a sale.').
 * - after: translate('Approves completed sales automatically.') when
 *   auto-approve is on, then the after-sale actions' sentences, or
 *   translate('No rules after a sale.').
 */
export function programRulesSummary(
  part: 'before' | 'after',
  values: ProgramEditorValues,
  lookups: ProgramSummaryLookups,
  i18n: EditorTranslation,
): string {
  const sentences =
    part === 'before'
      ? [...(lookups.saleRulesOn?.(values) ?? []), ...values.engagementFilters.map((id) => lookups.ruleSentence('engagementFilter', id))]
      : [
          ...(values.incentiveConfig.autoApprove ? [i18n.translate('Approves completed sales automatically.')] : []),
          ...values.postConversionActions.map((id) => lookups.ruleSentence('postConversionAction', id)),
        ]
  if (sentences.length > 0) return sentences.join(' ')

  return part === 'before' ? i18n.translate('No rules before a sale.') : i18n.translate('No rules after a sale.')
}

function rulesSummary(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): string {
  const sentences = [
    ...(lookups.saleRulesOn?.(values) ?? []),
    ...values.engagementFilters.map((id) => lookups.ruleSentence('engagementFilter', id)),
    ...(values.incentiveConfig.autoApprove ? [i18n.translate('Approves completed sales automatically.')] : []),
    ...values.postConversionActions.map((id) => lookups.ruleSentence('postConversionAction', id)),
  ]

  return sentences.length > 0 ? sentences.join(' ') : i18n.translate('No extra rules.')
}

function saleSummary(values: ProgramEditorValues, i18n: EditorTranslation): string {
  const { translate } = i18n
  const filters = values.lineItemFilters
  const filtered = filters.withTypes.length === 1 || filters.withSkus.length > 0 || filters.inCategories.length > 0 || filters.collaboratorOwned
  const products = filtered ? translate('Products that match') : translate('Products')
  const counts = values.transactionCompilers.includes('includeDiscounts') ? fill(translate('{products}, after discounts'), { products }) : products

  const parts: Array<[string, string]> = [
    ['includeShipping', translate('shipping')],
    ['includeFees', translate('fees')],
    ['includeTaxes', translate('taxes')],
  ]
  const included = parts.filter(([id]) => values.transactionCompilers.includes(id)).map(([, name]) => name)
  const excluded = parts.filter(([id]) => !values.transactionCompilers.includes(id)).map(([, name]) => name)

  const sentences = [`${counts}.`]
  if (included.length > 0) sentences.push(fill(translate('{parts} count too.'), { parts: capitalized(namesList(included, translate)) }))
  if (excluded.length > 0) sentences.push(fill(translate("{parts} don't count."), { parts: capitalized(namesList(excluded, translate)) }))

  return sentences.join(' ')
}

function earnSummary(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): string {
  const { translate } = i18n
  const config = values.incentiveConfig
  const amount = (cents: number | undefined) => (cents !== undefined && cents > 0 ? lookups.formatAmount(cents, values.units) : null)

  switch (values.incentiveType) {
    case 'saleTransactionPercentage':
      if (config.transactionPercent !== undefined && config.transactionPercent > 0) {
        return fill(translate('{percent}% of each sale.'), { percent: config.transactionPercent })
      }
      break
    case 'saleFixedPerTransaction': {
      const formatted = amount(config.payoutPerTransaction)
      if (formatted !== null) return fill(translate('{amount} for each sale.'), { amount: formatted })
      break
    }
    case 'saleFixedPerProduct': {
      const formatted = amount(config.payoutPerProduct)
      if (formatted !== null) return fill(translate('{amount} for each product sold.'), { amount: formatted })
      break
    }
    case 'leadFixed': {
      const formatted = amount(config.payoutPerLead)
      if (formatted !== null) return fill(translate('{amount} for each lead.'), { amount: formatted })
      break
    }
  }

  return translate('Not set yet.')
}
