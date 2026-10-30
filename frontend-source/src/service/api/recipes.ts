import { api } from './client'

// ---------------------------------------------------------------------------
// Types
// ---------------------------------------------------------------------------

export interface IncentiveArgs {
  amount?: number
  percentage?: number
  [key: string]: unknown
}

export interface ProgramDefinition {
  name: string
  description?: string
  incentiveType: string
  incentiveResolverType?: string
  units?: string
  status?: string
  /** Legacy flat shape; prefer `incentiveArgs` for all new recipes. */
  incentiveAmount?: number
  incentiveArgs?: IncentiveArgs
  engagementTypes?: Array<{ type: string; value: number }>
  transactionCompilers?: string[]
}

export interface ProgramGroupDefinition {
  name: string
  description?: string
  sorter?: string
  programs: string[]
}

export interface LineItemFilters {
  withTypes?: string[]
  collaboratorOwned?: boolean
  withSkus?: string[]
  inCategories?: Array<string | number>
}

export interface DistributorDefinition {
  name: string
  description?: string
  distributionResolver: string
  distributionPoolResolver?: string
  status?: string
  units?: string
  schedule?: unknown
  engagementTypes?: Array<{ type: string; value: number }>
  transactionCompilers?: string[]
  poolResolverArgs?: Record<string, unknown>
  lineItemFilters?: LineItemFilters
}

export interface CollaboratorDefinition {
  email: string
  firstName?: string
  lastName?: string
  status?: string
  aliases?: Array<{ type: string; value: string }>
  bindings?: Array<{
    programs?: string[]
    distributors?: string[]
  }>
  [key: string]: unknown
}

export interface RecipeMapping {
  localType: string
  localKey: string
  externalType: string
  externalId: string
}

export interface RecipeTrackingSettings {
  persistLastTouch?: boolean
  referralExpirationDays?: number
  [key: string]: unknown
}

export interface RecipeCommerceSettings {
  currency?: string
  [key: string]: unknown
}

export interface CurrencyDefinition {
  code?: string
  name: string
  symbol: string
  symbolPosition: 'before' | 'after'
  exchangeRate: number
}

export interface AutofulfillerDefinition {
  currency: string
  method: string
}

/**
 * One notification rule in a recipe: when the event happens, email the
 * audience. Only Siren Cloud applies these. The body is plain text, where a
 * blank line starts a new paragraph, or an editor document.
 */
export interface NotificationDefinition {
  event: string
  audience: 'collaborator' | 'org_admins' | 'property_admins' | 'custom'
  subject: string
  body: string | { type: 'doc'; content?: Array<Record<string, unknown>> }
  enabled?: boolean
  customAddress?: string
}

export interface RecipeData {
  version: number
  name: string
  description: string
  recipeId?: string
  programs?: Record<string, ProgramDefinition>
  programGroups?: Record<string, ProgramGroupDefinition>
  distributors?: Record<string, DistributorDefinition>
  currencies?: Record<string, CurrencyDefinition>
  autofulfillers?: Record<string, AutofulfillerDefinition>
  collaborators?: Record<string, CollaboratorDefinition>
  mappings?: RecipeMapping[]
  tracking?: RecipeTrackingSettings
  commerce?: RecipeCommerceSettings
  notifications?: Record<string, NotificationDefinition>
}

export type PreviewSectionType =
  | 'programs'
  | 'programGroups'
  | 'distributors'
  | 'currencies'
  | 'autofulfillers'
  | 'collaborators'
  | 'mappings'
  | 'tracking'
  | 'commerce'
  | 'notifications'

export type PreviewSectionCategory = 'ready' | 'requires-feature' | 'will-skip' | 'unknown'

export interface PreviewSample {
  key: string
  name: string
  meta: string[]
}

export interface PreviewSection {
  type: PreviewSectionType
  label: string
  count: number
  samples: PreviewSample[]
  category: PreviewSectionCategory
}

export interface PreviewResult {
  success: boolean
  preview: {
    name: string
    description: string
    version: number
    sections: PreviewSection[]
  }
}

export interface CreatedEntity {
  key: string
  id: number
  name: string
}

export interface CreatedCurrency {
  key: string
  code: string
  name: string
}

export interface CreatedAutofulfiller {
  key: string
  currency: string
  method: string
}

export interface CreatedEntities {
  programs: CreatedEntity[]
  programGroups: CreatedEntity[]
  distributors: CreatedEntity[]
  collaborators?: CreatedEntity[]
  currencies?: CreatedCurrency[]
  autofulfillers?: CreatedAutofulfiller[]
}

export type ImportJobStatus = 'queued' | 'running' | 'complete' | 'failed'

export type ImportStanzaType = PreviewSectionType

export interface ImportJobSnapshot {
  success: boolean
  jobId: string
  status: ImportJobStatus
  totalItems: number
  processedItems: number
  failedItems: number
  perStanzaTotals: Partial<Record<ImportStanzaType, number>>
  perStanzaProcessed: Partial<Record<ImportStanzaType, number>>
  created: CreatedEntities
  errorMessage: string | null
  dateCreated: string | null
}

export interface ImportJobListItem {
  jobId: string
  status: ImportJobStatus
  totalItems: number
  processedItems: number
  failedItems: number
  perStanzaTotals: Partial<Record<ImportStanzaType, number>>
  perStanzaProcessed: Partial<Record<ImportStanzaType, number>>
  dateCreated: string | null
  completedDate: string | null
  errorMessage: string | null
}

export interface ImportJobListResponse {
  success: boolean
  items: ImportJobListItem[]
}

/** Display labels keyed by stanza type. Matches the preview labels. */
export const STANZA_LABELS: Record<ImportStanzaType, string> = {
  programs: 'Programs',
  programGroups: 'Program Groups',
  distributors: 'Distributors',
  currencies: 'Custom Currencies',
  autofulfillers: 'Autofulfillers',
  collaborators: 'Collaborators',
  mappings: 'External mappings',
  tracking: 'Tracking settings',
  commerce: 'Commerce settings',
  notifications: 'Notifications',
}

/** @deprecated Use ImportJobSnapshot['created']. Retained for older tests. */
export interface ApplyResult {
  success: boolean
  created: CreatedEntities
}

export type ValidationErrorCode = 'MISSING_CAPABILITY' | 'UNKNOWN_VALUE' | 'PLAN_UPGRADE_REQUIRED'

export type ValidationErrorKind =
  | 'engagementType'
  | 'incentiveType'
  | 'incentiveResolverType'
  | 'distributionResolver'
  | 'transactionCompiler'
  | 'units'
  | 'sorter'
  | 'plan'

export interface ValidationError {
  path: string
  /** Developer-facing message — usually includes the list of valid values. */
  message: string
  /** Classification from the server. Absent on generic JSON Schema failures. */
  code?: ValidationErrorCode
  /** Plain-English message suitable for end-user display. */
  humanMessage?: string
  /** Registry kind when `code` is set; lets the UI group or translate errors. */
  kind?: ValidationErrorKind
  /** The offending registry id (e.g. `collaboratorFormSubmitted`). */
  capability?: string
}

// ---------------------------------------------------------------------------
// API functions
// ---------------------------------------------------------------------------

/**
 * Preview what a recipe would create (validation + summary) without persisting anything.
 */
export function previewRecipe(recipe: RecipeData): Promise<PreviewResult> {
  return api.post<PreviewResult>('/recipes/preview', recipe)
}

/**
 * Apply the recipe. Returns an import-job snapshot — the backend creates a
 * RecipeImportJob row, dispatches a task, and returns the job state.
 *
 * When the task strategy is synchronous (current SaaS default), the snapshot
 * is already terminal on first response. Under an async strategy, the caller
 * polls {@link getRecipeImport} until status reaches `complete` or `failed`.
 */
export function applyRecipe(recipe: RecipeData): Promise<ImportJobSnapshot> {
  return api.post<ImportJobSnapshot>('/recipes/apply', recipe)
}

/**
 * Fetch the current state of a recipe import job.
 */
export function getRecipeImport(jobId: string): Promise<ImportJobSnapshot> {
  return api.get<ImportJobSnapshot>(`/recipes/imports/${encodeURIComponent(jobId)}`)
}

/**
 * List recent recipe imports for the current tenant.
 */
export function listRecipeImports(limit = 25): Promise<ImportJobListResponse> {
  return api.get<ImportJobListResponse>('/recipes/imports', { limit })
}

export interface ExportSizesResponse {
  success: boolean
  sizes: Partial<Record<ImportStanzaType, number>>
}

export interface ExportResponse {
  success: boolean
  recipe: RecipeData
}

/**
 * Count exportable rows per stanza without generating the full payload.
 * Used by the Export UI to warn before a big download.
 */
export function countExportSizes(): Promise<ExportSizesResponse> {
  return api.get<ExportSizesResponse>('/recipes/export', { sizes: 1 })
}

/**
 * Fetch the exported recipe JSON. Pass a list of stanza types to include —
 * empty array means everything.
 */
export function exportRecipe(include: ImportStanzaType[] = []): Promise<ExportResponse> {
  const params: Record<string, string> = {}
  if (include.length > 0) params.include = include.join(',')
  return api.get<ExportResponse>('/recipes/export', params)
}
