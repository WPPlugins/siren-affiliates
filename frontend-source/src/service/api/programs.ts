import { api } from './client'
import type { DeletionBlockers } from '@service/components/DeleteConfirmDialog'
import type { ApiListResponse } from '@core/types/api'
import type { Program, ProgramInput } from '@core/types/program'
import { ProgramSchema } from '@core/schemas/program.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'
import { gatherSaleRules, saleRulesApi, spreadSaleRules, withSaleRuleFields } from './sale-rules'

const programResponse = ProgramSchema.passthrough()
const programListResponse = createApiListResponseSchema(programResponse)

/**
 * Normalize registry fields that may arrive as {id, name} objects into plain string IDs.
 *
 * @see ProgramsEditScreen resolveRegistryId for the original per-screen workaround.
 */
function resolveRegistryId(value: unknown): string {
  if (typeof value === 'string') return value
  if (value && typeof value === 'object' && 'id' in value) return String((value as { id: unknown }).id)
  return ''
}

/**
 * Normalize transaction compiler entries into plain string IDs.
 * Backend may return: string[] | {compiler: string}[] | {id: string|number, compiler?: string}[]
 */
function normalizeTransactionCompilers(compilers: unknown): string[] | undefined {
  if (!compilers || !Array.isArray(compilers)) return undefined
  return compilers.map((tc) => {
    if (typeof tc === 'string') return tc
    if (tc && typeof tc === 'object') {
      return String((tc as Record<string, unknown>).compiler || (tc as Record<string, unknown>).id || '')
    }
    return ''
  }).filter(Boolean)
}

/**
 * Normalize post-conversion actions into plain string IDs. The resolver returns a list of
 * `{ type: string }` objects (recipe round-trip shape); the form works with a flat id list.
 */
function normalizePostConversionActions(actions: unknown): string[] | undefined {
  if (!actions || !Array.isArray(actions)) return undefined
  return actions.map((a) => {
    if (typeof a === 'string') return a
    if (a && typeof a === 'object') return String((a as Record<string, unknown>).type || '')
    return ''
  }).filter(Boolean)
}

/**
 * Normalize a program response so registry fields are always plain strings.
 * The backend may return incentiveType/incentiveResolverType as {id, name} objects
 * and transactionCompilers as {id, compiler} objects.
 */
function normalizeProgram<T extends Partial<Program>>(program: T): T {
  return {
    ...program,
    incentiveType: resolveRegistryId(program.incentiveType),
    incentiveResolverType: resolveRegistryId(program.incentiveResolverType),
    ...(program.transactionCompilers !== undefined && {
      transactionCompilers: normalizeTransactionCompilers(program.transactionCompilers),
    }),
    ...(program.postConversionActions !== undefined && {
      postConversionActions: normalizePostConversionActions(program.postConversionActions),
    }),
    ...(program.engagementFilters !== undefined && {
      // Resolver returns a flat id list; normalize defensively (accepts strings or {type}).
      engagementFilters: normalizePostConversionActions(program.engagementFilters),
    }),
  }
}

/**
 * Transform ProgramInput to backend-expected format.
 * Backend expects:
 * - each sale rule as its own boolean field, not under `saleRules`
 * - 'incentiveTypeArgs' not 'incentiveConfig'
 * - engagementTypes as { [type]: { calculationType, calculationArgs } } —
 *   produced as-is by ProgramsEditScreen, so no extra wrapping here.
 */
function transformProgramInput(input: ProgramInput): Record<string, unknown> {
  const { incentiveConfig, engagementTypes, ...rest } = spreadSaleRules(input)
  return {
    ...rest,
    incentiveTypeArgs: incentiveConfig,
    engagementTypes,
  }
}

/**
 * Default fields to fetch for program list views.
 * These are the minimum fields needed for table display.
 */
const DEFAULT_LIST_FIELDS = [
  'id',
  'name',
  'description',
  'status',
  'incentiveType',
  'incentiveResolverType',
  'programGroupId',
  'units',
  'collaboratorCount',
  'engagementsCount',
]

/**
 * The list's fields plus what a draft's row needs to count its finished
 * steps: `sectionsDone` reads the saved steps, the engagement types and the
 * incentive amount.
 */
export const LIST_FIELDS_WITH_DRAFT_STATE = [...DEFAULT_LIST_FIELDS, 'setupProgress', 'engagementTypes', 'incentiveCalculation']

export interface ListProgramsParams {
  // Offset-based pagination (preferred)
  offset?: number
  number?: number
  // Page-based pagination (backward compat - converted to offset/number)
  page?: number
  perPage?: number
  // Filters
  search?: string
  status?: string
  incentiveType?: string
  resolverType?: string
  programGroupId?: number
  /** Only programs this trigger event starts, such as `referredSiteVisit`. */
  engagementType?: string
  units?: string
  orderBy?: string
  order?: 'asc' | 'desc'
  /** Fields to include in response. Defaults to standard list fields if not provided. */
  fields?: string[]
}

/** The engagement type that counts a purchase by a customer linked to a collaborator. */
export const LINKED_PURCHASE_TYPE = 'opportunityBoundToCollaborator'

/**
 * The engagement type ids a program counts, from either shape the server
 * sends, or null when the answer carries no list.
 */
function engagementTypeIds(engagementTypes: unknown): string[] | null {
  if (Array.isArray(engagementTypes)) {
    return engagementTypes.map((entry) => (entry !== null && typeof entry === 'object' && 'type' in entry ? String(entry.type) : String(entry)))
  }

  return engagementTypes !== null && typeof engagementTypes === 'object' ? Object.keys(engagementTypes) : null
}

export const programsApi = {
  /**
   * List programs with pagination, search, filtering, and sorting.
   */
  list: (params?: ListProgramsParams) => {
    // Convert page/perPage to offset/number if provided
    const perPage = params?.perPage ?? params?.number ?? 10
    const page = params?.page ?? 1
    const offset = params?.offset ?? (page - 1) * perPage
    const number = params?.number ?? perPage

    const fields = params?.fields ?? DEFAULT_LIST_FIELDS

    return api.get<ApiListResponse<Program>>('/programs', {
      offset,
      number,
      s: params?.search,
      status: params?.status,
      incentiveType: params?.incentiveType,
      incentiveResolverType: params?.resolverType,
      programGroupId: params?.programGroupId,
      engagementType: params?.engagementType,
      units: params?.units,
      orderBy: params?.orderBy,
      order: params?.order,
      fields: fields.join(','),
    }).then((response) => ({
        ...response,
        items: response.items.map(normalizeProgram),
      }))
      .then(response => programListResponse.parse(response) as ApiListResponse<Program>)
  },

  /**
   * What decides whether a collaborator earns on their own orders in the
   * program, read in one request: whether "Leave out a collaborator's own
   * purchases" is on (a program with nothing saved reads as the rule's
   * default, on, and false when the server does not carry the rule), and
   * whether the program counts a linked customer's purchases (the engagement
   * type `opportunityBoundToCollaborator`), which is how a collaborator's own
   * order reaches their record.
   */
  ownOrderEarningRules: (id: number) =>
    api
      .get<{ excludeOwnPurchases?: unknown; engagementTypes?: unknown }>(`/programs/${id}`, { fields: 'id,excludeOwnPurchases,engagementTypes' })
      .then((response) => ({
        leavesOutOwnPurchases: response.excludeOwnPurchases === true,
        // An answer with no list reads as counting, so no warning rests on
        // a field the server left out.
        countsLinkedPurchases: engagementTypeIds(response.engagementTypes)?.includes(LINKED_PURCHASE_TYPE) ?? true,
      })),

  /**
   * Get a single program by ID with all fields needed for editing.
   */
  get: (id: number) => saleRulesApi.ids().then((ruleIds) => api.get<Program>(`/programs/${id}`, {
    fields: withSaleRuleFields([
      'id',
      'name',
      'description',
      'status',
      'units',
      'incentiveType',
      'incentiveResolverType',
      'programGroupId',
      'collaboratorGroupId',
      'collaboratorIds',
      'expirationDays',
      'engagementTypes',
      'transactionCompilers',
      'incentiveCalculation',
      'lineItemFilters',
      'postConversionActions',
      'engagementFilters',
      'createdDate',
      'modifiedDate',
      'collaboratorCount',
      'engagementsCount',
      'setupProgress',
    ], ruleIds),
  }).then(normalizeProgram)
    .then(response => gatherSaleRules(programResponse.parse(response) as Program, ruleIds))),

  /**
   * Create a new program.
   */
  create: (input: ProgramInput) =>
    api.post<Program>('/programs', transformProgramInput(input)),

  /**
   * Update an existing program.
   */
  update: (id: number, input: ProgramInput) =>
    api.put<Program>(`/programs/${id}`, transformProgramInput(input)),

  /**
   * Delete a program.
   */
  delete: (id: number) => api.delete<void>(`/programs/${id}`),

  /**
   * What the program still has attached: rewards it produced that have not
   * been paid out. A permanent delete is refused while any of it exists.
   */
  deletionBlockers: (id: number) =>
    api.get<DeletionBlockers>(`/programs/${id}/deletion-blockers`),

  /**
   * Perform bulk action on multiple programs.
   */
  bulk: (action: 'activate' | 'deactivate' | 'restore' | 'delete' | 'permanent_delete', ids: number[]) =>
    api.post<ProgramBulkResult>('/programs/bulk', { action, ids }),
}

/**
 * What the bulk route answers, as ProgramBulkAction.php returns it. `notReady`
 * and `busy` hold program ids. `skipped` holds the programs the move was not
 * allowed for or could not be read for, each with a reason code. Each list is
 * empty when none.
 */
export interface ProgramBulkResult {
  success: boolean
  affected: number
  notReady: number[]
  busy: number[]
  skipped: Array<{ id: number; reason: string }>
}
