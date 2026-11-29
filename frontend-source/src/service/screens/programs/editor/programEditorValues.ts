import type { EngagementTypesInput, IncentiveConfig, Program, ProgramInput, ProgramStatus } from '@core/types/program'
import type { SaleRuleValues } from '@core/types/sale-rule'
import { saleRuleChangesToSend } from '@service/api/sale-rules'
import { earnerPayload } from '@service/components/editor/earners'
import type { EarnerSelection } from '@service/components/editor/earners'
import { EMPTY_LINE_ITEM_FILTERS, lineItemFiltersFromRecord, lineItemFiltersPayload } from '@service/components/editor/line-item-filters'
import type { LineItemFilterValues } from '@service/components/editor/types'
import type { ProgramGroupChoice } from '@service/components/program-groups/ProgramGroupFieldSlot'

/** One engagement type as the editor holds it. */
export interface EngagementTypeValue {
  enabled: boolean
  calculationType: string
  calculationArgs: Record<string, unknown>
}

/**
 * Everything the program editor and the create wizard hold, in one shape, so
 * the edit cards, the wizard steps, the summaries and the preview read the
 * same values.
 */
export interface ProgramEditorValues {
  name: string
  description: string
  status: ProgramStatus
  /** The currency code, or '' when none is chosen yet. */
  units: string
  programGroupId: number | null
  /** The inline field's saved choice or unsaved group draft. */
  programGroupChoice: ProgramGroupChoice
  /** The group held when this editor loaded, used to reject it during a retry lookup. */
  programGroupOriginalId: number | null
  earners: EarnerSelection
  /** Days a link lasts, or null for no limit. */
  expirationDays: number | null
  engagementTypes: Record<string, EngagementTypeValue>
  incentiveResolverType: string
  incentiveType: string
  incentiveConfig: IncentiveConfig
  /** Transaction compiler ids that are on, such as `includeLineItems`. */
  transactionCompilers: string[]
  lineItemFilters: LineItemFilterValues
  postConversionActions: string[]
  engagementFilters: string[]
  /** Each sale rule's saved value, by rule id. Absent on a new program. */
  saleRules?: SaleRuleValues
  /** The program was read without its rules: the builder shows the load error and a save sends none. */
  saleRulesUnread?: boolean
  /** The rules a person changed. Only these are saved, so an unchanged save writes no rule. */
  saleRuleChanges?: SaleRuleValues
  /** The wizard steps this draft has been through. */
  setupProgress: string[]
}

const DEFAULT_RESOLVER = 'newestBindingWins'
const DEFAULT_INCENTIVE = 'saleTransactionPercentage'
const DEFAULT_COMPILERS = ['includeLineItems', 'includeDiscounts']

/**
 * A new program's values: a draft with the defaults the wizard starts from.
 * Attribution starts as `newestBindingWins`, the incentive as
 * `saleTransactionPercentage`, the compilers as `includeLineItems` and
 * `includeDiscounts`, credit as `['sale']`, and everything else empty.
 */
export function newProgramValues(): ProgramEditorValues {
  return {
    name: '',
    description: '',
    status: 'draft',
    units: '',
    programGroupId: null,
    programGroupChoice: { kind: 'none' },
    programGroupOriginalId: null,
    earners: { mode: 'direct', collaboratorGroupId: null, collaboratorIds: [] },
    expirationDays: null,
    engagementTypes: {},
    incentiveResolverType: DEFAULT_RESOLVER,
    incentiveType: DEFAULT_INCENTIVE,
    incentiveConfig: { activeConversionTypes: ['sale'] },
    transactionCompilers: [...DEFAULT_COMPILERS],
    lineItemFilters: { ...EMPTY_LINE_ITEM_FILTERS },
    postConversionActions: [],
    engagementFilters: [],
    setupProgress: [],
  }
}

/**
 * Reads a saved program into the editor. Missing settings read as the new
 * program's defaults. Engagement types arrive as a list and become a map
 * keyed by type, each `enabled: true`. A group binding wins over direct
 * collaborators when a legacy record holds both.
 */
export function programEditorValuesFromProgram(program: Program): ProgramEditorValues {
  const defaults = newProgramValues()
  const engagementTypes: Record<string, EngagementTypeValue> = {}
  for (const entry of program.engagementTypes ?? []) {
    engagementTypes[entry.type] = {
      enabled: true,
      calculationType: entry.calculationType,
      calculationArgs: { ...entry.calculationArgs },
    }
  }

  const groupId = program.collaboratorGroupId ?? null

  return {
    name: program.name ?? '',
    description: program.description ?? '',
    status: program.status,
    units: program.units ?? '',
    programGroupId: program.programGroupId ?? null,
    programGroupChoice: program.programGroupId == null ? { kind: 'none' } : { kind: 'picked', id: program.programGroupId },
    programGroupOriginalId: program.programGroupId ?? null,
    earners: groupId !== null
      ? { mode: 'group', collaboratorGroupId: groupId, collaboratorIds: [] }
      : { mode: 'direct', collaboratorGroupId: null, collaboratorIds: [...(program.collaboratorIds ?? [])] },
    expirationDays: program.expirationDays ? program.expirationDays : null,
    engagementTypes,
    incentiveResolverType: program.incentiveResolverType || defaults.incentiveResolverType,
    incentiveType: program.incentiveType || defaults.incentiveType,
    incentiveConfig: program.incentiveConfig ?? defaults.incentiveConfig,
    transactionCompilers: program.transactionCompilers ? [...program.transactionCompilers] : defaults.transactionCompilers,
    lineItemFilters: lineItemFiltersFromRecord(program.lineItemFilters),
    postConversionActions: [...(program.postConversionActions ?? [])],
    engagementFilters: [...(program.engagementFilters ?? [])],
    ...(program.saleRules !== undefined && { saleRules: { ...program.saleRules } }),
    ...(program.saleRulesUnread === true && { saleRulesUnread: true }),
    setupProgress: [...(program.setupProgress ?? [])],
  }
}

/**
 * What a save sends. Only enabled engagement types are sent, in the
 * `{ [type]: { calculationType, calculationArgs } }` shape. An empty link
 * expiry sends 0, which clears a saved one. Line item filters are sent only
 * while `includeLineItems` is on, and then with every key. `engagementFilters`
 * is sent only when `canUseCustomerFilters` is true, since the route refuses
 * it on a plan without them. Only the sale rules a person changed are sent,
 * so an unchanged save writes none and a new program takes each rule's
 * default. `setupProgress` is sent only for a draft.
 */
export function programPayload(
  values: ProgramEditorValues,
  options: { status: ProgramStatus; canUseCustomerFilters: boolean },
): ProgramInput {
  const engagementTypes: EngagementTypesInput = {}
  for (const [type, entry] of Object.entries(values.engagementTypes)) {
    if (entry.enabled) {
      engagementTypes[type] = { calculationType: entry.calculationType, calculationArgs: entry.calculationArgs }
    }
  }

  const payload: ProgramInput = {
    name: values.name,
    description: values.description,
    status: options.status,
    units: values.units,
    incentiveType: values.incentiveType,
    incentiveResolverType: values.incentiveResolverType,
    incentiveConfig: values.incentiveConfig,
    transactionCompilers: values.transactionCompilers,
    expirationDays: values.expirationDays ?? 0,
    engagementTypes,
    postConversionActions: values.postConversionActions,
    ...(values.programGroupChoice.kind === 'new'
      ? {}
      : { programGroupId: values.programGroupChoice.kind === 'none' ? null : values.programGroupChoice.id }),
    ...earnerPayload(values.earners),
  }

  if (values.transactionCompilers.includes('includeLineItems')) {
    payload.lineItemFilters = lineItemFiltersPayload(values.lineItemFilters)
  }
  if (options.canUseCustomerFilters) {
    payload.engagementFilters = values.engagementFilters
  }
  const saleRules = saleRuleChangesToSend(values)
  if (saleRules !== undefined) payload.saleRules = saleRules
  if (options.status === 'draft') {
    payload.setupProgress = values.setupProgress
  }

  return payload
}
