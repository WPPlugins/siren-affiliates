import { fill, namesList } from '@service/i18n/text'
import { limitChips, type EditorTranslation, type SectionChip, type SectionFacts } from '@service/components/editor/types'
import type { ProgramSectionKey } from '@service/components/editor/programSectionList'
import type { ProgramEditorValues } from './programEditorValues'
import type { ProgramSummaryLookups } from './programSections'

const DEFAULT_RESOLVER = 'newestBindingWins'

function capitalized(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1)
}

/** Drops the full stop a sentence ends with, so it reads as a chip. */
function bare(text: string): string {
  return text.replace(/[.]$/, '')
}

/**
 * What a closed program card shows: the setting as a headline, then one chip
 * per fact. `programSectionSummary` keeps the sentence form, which the create
 * wizard's Review lists. `extraLinks` holds the cascade lines the Links card
 * adds, such as "2 levels above the collaborator: 100 and 50 points".
 *
 * - basics: the program's name, then a status chip (Active, Draft or
 *   Inactive), the currency, what it rewards, the program group and where it
 *   runs.
 * - who: the count of collaborators, or the group's name, then up to three
 *   names with "+N more", or the group's structure and member count.
 * - links: how long a customer stays linked, then one chip per way a
 *   customer gets linked, with its points.
 * - rules: how many rules are set, then each rule, the sale rules that are
 *   on first. With none, a quiet "No extra rules".
 * - credit: the attribution choice. The default reads quieter.
 * - sale: what counts, then each part that counts, and each that does not in
 *   quiet type.
 * - earn: the reward itself, such as "20% of each sale", in the largest type.
 */
export function programSectionFacts(
  key: ProgramSectionKey,
  values: ProgramEditorValues,
  lookups: ProgramSummaryLookups,
  i18n: EditorTranslation,
  extraLinks: string[] = [],
): SectionFacts {
  switch (key) {
    case 'basics':
      return basicsFacts(values, lookups, i18n)
    case 'who':
      return whoFacts(values, lookups, i18n)
    case 'links':
      return linksFacts(values, lookups, i18n, extraLinks)
    case 'rules':
      return rulesFacts(values, lookups, i18n)
    case 'credit':
      return {
        headline: lookups.resolverTitle(values.incentiveResolverType),
        muted: values.incentiveResolverType === DEFAULT_RESOLVER,
        chips: [],
        prominence: 'low',
      }
    case 'sale':
      return saleFacts(values, i18n)
    case 'earn':
      return earnFacts(values, lookups, i18n)
  }
}

function basicsFacts(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): SectionFacts {
  const { translate } = i18n
  const chips: SectionChip[] = []

  if (values.status === 'active') chips.push({ text: translate('Active'), tone: 'positive' })
  else if (values.status === 'draft') chips.push({ text: translate('Draft'), tone: 'warning' })
  else chips.push({ text: translate('Inactive'), muted: true })

  if (values.units !== '') chips.push({ label: translate('Currency'), text: lookups.currencyName(values.units) })

  const conversions = values.incentiveConfig.activeConversionTypes ?? []
  const rewards: string[] = []
  if (conversions.includes('sale')) rewards.push(translate('first sales'))
  if (conversions.includes('renewal')) rewards.push(translate('renewals'))
  if (conversions.includes('lead')) rewards.push(translate('leads'))
  if (rewards.length > 0) chips.push({ label: translate('Rewards'), text: namesList(rewards, translate) })

  const group = values.programGroupId === null ? null : lookups.programGroupName(values.programGroupId)
  if (group !== null) chips.push({ label: translate('Group'), text: group })

  if (lookups.runsOn === 'all') chips.push({ label: translate('Runs on'), text: translate('every property') })
  else if (Array.isArray(lookups.runsOn)) {
    const shown = lookups.runsOn.slice(0, 2)
    const rest = lookups.runsOn.length - shown.length
    const names = rest > 0 ? fill(translate('{names} and {count} more'), { names: shown.join(', '), count: rest }) : namesList(shown, translate)
    chips.push({ label: translate('Runs on'), text: names })
  }

  return { headline: values.name !== '' ? values.name : translate('Unnamed program'), muted: values.name === '', chips, prominence: 'medium' }
}

function whoFacts(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): SectionFacts {
  const { translate, translatePlural } = i18n
  const { earners } = values

  if (earners.mode === 'group' && earners.collaboratorGroupId !== null) {
    const group = lookups.collaboratorGroup(earners.collaboratorGroupId)
    if (group !== null) {
      return {
        headline: group.name,
        prominence: 'medium',
        chips: [
          { text: capitalized(group.structureName.replace(/^an? /, '')) },
          { text: fill(translatePlural('{count} member', '{count} members', group.memberCount), { count: group.memberCount }) },
        ],
      }
    }
  }

  const ids = earners.mode === 'direct' ? earners.collaboratorIds : []
  if (ids.length === 0) return { headline: translate('No one yet'), muted: true, chips: [], prominence: 'medium' }

  const names = ids.map((id) => ({ text: lookups.collaboratorName(id) }))

  return {
    headline: fill(translatePlural('{count} collaborator', '{count} collaborators', ids.length), { count: ids.length }),
    prominence: 'medium',
    chips: limitChips(names, 3, i18n),
  }
}

function linksFacts(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation, extraLinks: string[]): SectionFacts {
  const { translate, translatePlural } = i18n
  const chips: SectionChip[] = []

  for (const [type, entry] of Object.entries(values.engagementTypes)) {
    if (!entry.enabled) continue
    const points = Number(entry.calculationArgs.value) || 0
    chips.push({ label: capitalized(lookups.engagementPhrase(type)), text: fill(translatePlural('{points} point', '{points} points', points), { points }) })
  }

  if (chips.length === 0) return { headline: translate('Nothing links a customer yet'), muted: true, chips: [], prominence: 'low' }

  const days = values.expirationDays
  const hasLimit = days !== null && days > 0
  const headline = hasLimit
    ? fill(translatePlural('A customer stays linked for {count} day', 'A customer stays linked for {count} days', days), { count: days })
    : translate('A customer stays linked with no time limit')

  return {
    headline,
    muted: !hasLimit,
    prominence: 'low',
    chips: [...chips, ...extraLinks.map((text) => ({ text: bare(text) }))],
  }
}

function rulesFacts(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): SectionFacts {
  const { translate, translatePlural } = i18n
  const rules = [
    ...(lookups.saleRulesOn?.(values) ?? []).map(bare),
    ...values.engagementFilters.map((id) => bare(lookups.ruleSentence('engagementFilter', id))),
    ...(values.incentiveConfig.autoApprove ? [bare(translate('Approves completed sales automatically.'))] : []),
    ...values.postConversionActions.map((id) => bare(lookups.ruleSentence('postConversionAction', id))),
  ]

  if (rules.length === 0) return { headline: translate('No extra rules'), muted: true, chips: [], prominence: 'low' }

  return {
    headline: fill(translatePlural('{count} rule', '{count} rules', rules.length), { count: rules.length }),
    prominence: 'low',
    chips: limitChips(
      rules.map((text) => ({ text })),
      3,
      i18n,
    ),
  }
}

function saleFacts(values: ProgramEditorValues, i18n: EditorTranslation): SectionFacts {
  const { translate } = i18n
  const filters = values.lineItemFilters
  const filtered = filters.withTypes.length === 1 || filters.withSkus.length > 0 || filters.inCategories.length > 0 || filters.collaboratorOwned
  const compilers = values.transactionCompilers

  const chips: SectionChip[] = []
  if (compilers.includes('includeDiscounts')) chips.push({ text: translate('After discounts') })
  const parts: Array<[string, string, string]> = [
    ['includeShipping', translate('Shipping counts'), translate("Shipping doesn't count")],
    ['includeFees', translate('Fees count'), translate("Fees don't count")],
    ['includeTaxes', translate('Taxes count'), translate("Taxes don't count")],
  ]
  for (const [id, counts, doesNot] of parts) {
    chips.push(compilers.includes(id) ? { text: counts } : { text: doesNot, muted: true })
  }

  return { headline: filtered ? translate('Products that match') : translate('All products'), muted: !filtered, chips, prominence: 'low' }
}

function earnFacts(values: ProgramEditorValues, lookups: ProgramSummaryLookups, i18n: EditorTranslation): SectionFacts {
  const { translate } = i18n
  const config = values.incentiveConfig
  const amount = (cents: number | undefined) => (cents !== undefined && cents > 0 ? lookups.formatAmount(cents, values.units) : null)
  const headline = (text: string): SectionFacts => ({ headline: text, chips: [], prominence: 'high' })

  switch (values.incentiveType) {
    case 'saleTransactionPercentage':
      if (config.transactionPercent !== undefined && config.transactionPercent > 0) {
        return headline(fill(translate('{percent}% of each sale'), { percent: config.transactionPercent }))
      }
      break
    case 'saleFixedPerTransaction': {
      const formatted = amount(config.payoutPerTransaction)
      if (formatted !== null) return headline(fill(translate('{amount} for each sale'), { amount: formatted }))
      break
    }
    case 'saleFixedPerProduct': {
      const formatted = amount(config.payoutPerProduct)
      if (formatted !== null) return headline(fill(translate('{amount} for each product sold'), { amount: formatted }))
      break
    }
    case 'leadFixed': {
      const formatted = amount(config.payoutPerLead)
      if (formatted !== null) return headline(fill(translate('{amount} for each lead'), { amount: formatted }))
      break
    }
  }

  return { headline: translate('Not set yet'), muted: true, chips: [], prominence: 'high' }
}
