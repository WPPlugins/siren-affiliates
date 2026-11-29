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
  /**
   * A metric with no `calculationType` is `fixed`, and pays its `value`, in
   * minor units. Any other calculation reads `args`. A sale metric's
   * `triggerArgs` name the recipe's own program and program group keys.
   */
  engagementTypes?: Array<{
    type: string
    value?: number
    calculationType?: string
    args?: Record<string, unknown>
    triggerArgs?: { programScope?: 'any' | 'listed'; programs?: string[]; programGroups?: string[] }
  }>
  transactionCompilers?: string[]
  poolResolverArgs?: Record<string, unknown>
  lineItemFilters?: LineItemFilters
  conditions?: Array<{ type: string; args?: Record<string, unknown> }>
}

/** A link from a collaborator to a program, distributor or collaborator group. */
export interface CollaboratorBinding {
  targetType: 'program' | 'distributor' | 'collaboratorGroup'
  /** A record the recipe creates, by its recipe key. */
  targetKey?: string
  /** A record that already exists, by its id. */
  targetId?: number
}

/** What happens to someone the recipe names who is already in Siren, matched by email. */
export type CollaboratorOnExisting = 'merge' | 'update' | 'skip'

/** Emails the collaborator a link to set up their account. */
export interface CollaboratorInvitationDefinition {
  /** The organization's own words, as plain text. */
  message?: string
  /** The status an invited collaborator gets when they accept. */
  statusOnAccept?: 'active' | 'pending'
}

export interface CollaboratorDefinition {
  email: string
  firstName?: string
  lastName?: string
  fullName?: string
  status?: string
  /** Set exactly as given. */
  referralCode?: string
  aliases?: Array<{ type: string; value: string }>
  coupons?: Array<{ code: string; integration?: string; propertyId?: number }>
  bindings?: Array<CollaboratorBinding | { programs?: string[]; distributors?: string[] }>
  /** Custom fields, key to text value. */
  meta?: Record<string, string>
  onExisting?: CollaboratorOnExisting
  invitation?: CollaboratorInvitationDefinition
  [key: string]: unknown
}

/** Who owns a product: a collaborator by email, referral code, id, or recipe key. */
export type ProductOwnerReference = { email: string } | { referralCode: string } | { collaboratorId: number } | { collaboratorKey: string }

/**
 * One product, found by its SKU or by its store's id with the integration.
 * Products come from stores, so a bare SKU never makes one.
 */
export interface ProductDefinition {
  sku?: string
  platformId?: string
  integration?: string
  /** The store (Property). Left out, every store, as on a WordPress site. */
  propertyId?: number
  name?: string
  /** Up to ten. Never empty. */
  owners?: ProductOwnerReference[]
  /** `replace`, the default, makes these the product's whole list. `add` keeps the ones it has. */
  ownersMode?: 'replace' | 'add'
  onExisting?: 'update' | 'skip'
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

/** One of the org's own trigger events, which its site sends with an API key. Siren Cloud only. */
export interface CustomEventDefinition {
  name: string
  description?: string
  fieldSchema?: { fields: Record<string, { type: string; required?: boolean }> }
}

/**
 * The kind of record a recipe variable stands for. `program` and
 * `programGroup` ship at launch. The server keeps the list open, so a later
 * domain can add a kind without a change here.
 */
export type RecipeVariableType = 'program' | 'programGroup' | (string & {})

/**
 * A question the recipe asks at import: "which of your records is this?".
 * The identifier is the variable's key in `variables`, and the recipe uses it
 * wherever it would use a key of the same kind, such as a distributor's
 * `triggerArgs.programs`.
 */
export interface RecipeVariableDefinition {
  type: RecipeVariableType
  /** What the importer is asked about, such as "Dealer program". */
  name: string
  /** One more sentence of help shown under the name. */
  help?: string
}

/** One variable as the preview reports it, in recipe order. */
export interface RecipeVariablePreview {
  key: string
  type: RecipeVariableType
  name: string
  help: string | null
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
  products?: Record<string, ProductDefinition>
  mappings?: RecipeMapping[]
  tracking?: RecipeTrackingSettings
  commerce?: RecipeCommerceSettings
  notifications?: Record<string, NotificationDefinition>
  /** Programs and distributors name one as `customEvent:<key>`. */
  customEvents?: Record<string, CustomEventDefinition>
  /** Records the recipe asks the importer to choose, by identifier. */
  variables?: Record<string, RecipeVariableDefinition>
}

export type PreviewSectionType =
  | 'programs'
  | 'programGroups'
  | 'distributors'
  | 'currencies'
  | 'autofulfillers'
  | 'collaborators'
  | 'products'
  | 'mappings'
  | 'tracking'
  | 'commerce'
  | 'notifications'
  | 'customEvents'

export type PreviewSectionCategory = 'ready' | 'requires-feature' | 'will-skip' | 'unknown'

export interface PreviewSample {
  key: string
  name: string
  meta: string[]
  /** True when what the sample creates acts as soon as it is made, when the section carries it. */
  enabled?: boolean
  /** The status what the sample creates arrives with (draft, active or inactive), when the section carries one. */
  status?: 'draft' | 'active' | 'inactive'
}

/** One problem or notice the preview found on a collaborator entry. */
export interface PreviewEntryMessage {
  field: string
  message: string
}

/** What the preview found for one collaborator entry, by its recipe key. */
export interface CollaboratorPreviewEntry {
  /** Products also answer `missing` (no store sends it) and `ambiguous` (a SKU several products share), with a problem. */
  match: 'new' | 'existing' | 'missing' | 'ambiguous'
  /** The matched collaborator's status, when they are already in Siren. */
  existingStatus: string | null
  /** Errors: the entry can't be imported as it stands. */
  problems: PreviewEntryMessage[]
  /** Information only. */
  notices: PreviewEntryMessage[]
  coupons?: Array<{ code: string; state: 'store' | 'waiting' | 'taken' }>
  invitation?: 'send' | 'alreadyInvited' | 'hasAccount' | null
}

/** What the import's invitation emails would do. */
export interface PreviewInvitations {
  /** False when this site can't send invitation emails. */
  available: boolean
  /** True when the emails wait for the owner to confirm their email address. */
  held: boolean
  /** Exactly how many emails the import sends. */
  count: number
}

export interface PreviewSection {
  type: PreviewSectionType
  label: string
  count: number
  samples: PreviewSample[]
  category: PreviewSectionCategory
  /** The collaborators section only: what each entry would do, by recipe key. */
  entries?: Record<string, CollaboratorPreviewEntry>
  /** The collaborators section only. */
  invitations?: PreviewInvitations
}

export interface PreviewResult {
  success: boolean
  preview: {
    name: string
    description: string
    version: number
    sections: PreviewSection[]
    invitations?: PreviewInvitations
    /** The recipe's variables. Empty or absent when it asks nothing. */
    variables?: RecipeVariablePreview[]
  }
  invitations?: PreviewInvitations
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
  collaboratorGroups?: CreatedEntity[]
  collaborators?: CreatedEntity[]
  currencies?: CreatedCurrency[]
  autofulfillers?: CreatedAutofulfiller[]
}

export type ImportJobStatus = 'queued' | 'running' | 'complete' | 'failed'

export type ImportStanzaType = PreviewSectionType

/** Where an import came from. A CSV import keeps its file name and column mapping. */
export interface RecipeImportSource {
  kind: 'csv'
  fileName: string
  /** Each column header to the field it filled, such as `email` or `meta:tier`. */
  mapping: Record<string, string>
}

/** What happened to one collaborator entry. */
export interface CollaboratorImportResult {
  key: string
  email: string
  outcome: 'added' | 'updated' | 'skipped' | 'failed'
  /** Why, for skipped and failed. */
  reason: string | null
  /** Smaller problems on an entry that was still imported. */
  notes: Array<string | PreviewEntryMessage>
  emailed: 'queued' | 'alreadyInvited' | 'hasAccount' | null
}

export interface CollaboratorImportSummary {
  added: number
  updated: number
  skipped: number
  failed: number
  emailed: number
}

/** What happened to one product entry. */
export interface ProductImportResult {
  key: string
  /** What the row goes by, such as its SKU or name. */
  label: string
  outcome: 'added' | 'updated' | 'skipped' | 'failed'
  reason: string | null
  notes: Array<string | PreviewEntryMessage>
}

export interface ProductImportSummary {
  added: number
  updated: number
  skipped: number
  failed: number
}

/**
 * One existing record an import was linked to through a recipe variable, as
 * the job detail's `linkedRecords` lists it. `name` is the variable's name and
 * `recordName` the record's name at the time of import.
 */
export interface ImportLinkedRecord {
  key: string
  name: string
  type: 'program' | 'programGroup'
  id: number
  recordName: string
}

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
  /**
   * Why a failed import failed, when the server knows a kind the screen can
   * act on. 'variableAnswers' means a chosen record was gone by the time the
   * import ran, so nothing was created and the person can import again and
   * choose another.
   */
  failureKind?: 'variableAnswers' | null
  /**
   * The existing records the recipe's answers linked it to, in recipe order.
   * Empty for an import without variables. An older server leaves it out.
   */
  linkedRecords?: ImportLinkedRecord[]
  dateCreated: string | null
  collaboratorResults?: CollaboratorImportResult[]
  collaboratorSummary?: CollaboratorImportSummary
  productResults?: ProductImportResult[]
  productSummary?: ProductImportSummary
  source?: RecipeImportSource | null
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
  source?: RecipeImportSource | null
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
  products: 'Products',
  mappings: 'External mappings',
  tracking: 'Tracking settings',
  commerce: 'Commerce settings',
  notifications: 'Notifications',
  customEvents: 'Events',
}

/**
 * How many entries an import handled in sections this screen has no label
 * for. Such a section belongs to a feature this edition leaves out: the
 * import reports each of its entries as handled, so progress reaches its
 * total, and sets none of them up.
 */
export function unlabeledEntries(snapshot: Pick<ImportJobSnapshot, 'perStanzaProcessed'>): number {
  return Object.entries(snapshot.perStanzaProcessed)
    .filter(([type]) => !(type in STANZA_LABELS))
    .reduce((sum, [, count]) => sum + (count ?? 0), 0)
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
  | 'variableType'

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
 * How an import should run, sent beside the recipe. The server takes these
 * off before it reads the recipe.
 * - `configurationOnly` leaves out the recipe's collaborators, the members of
 *   its collaborator groups and its mappings, such as sample people.
 * - `paused` creates its programs and distributors inactive.
 * - `importKey` names the import. A named import applies once per
 *   organization, and a second apply under the same key answers 409 with the
 *   earlier job. An apply with no key runs every time.
 * - `source` says where the recipe came from, such as a CSV file and its
 *   column mapping. The job keeps it, so the next CSV import can reuse it.
 * - `variableAnswers` answers the recipe's variables, each identifier to the
 *   id of an existing record of the variable's type. The recipe itself is sent
 *   unchanged. The apply refuses with 422 and a field error at
 *   `variableAnswers.<identifier>` when one is missing or names a record this
 *   organization can't use.
 */
export interface RecipeImportOptions {
  configurationOnly?: boolean
  paused?: boolean
  importKey?: string
  source?: RecipeImportSource
  variableAnswers?: Record<string, number>
}

/** The error type a second apply under the same import key answers with. */
export const RECIPE_ALREADY_APPLIED = 'RECIPE_ALREADY_APPLIED'

/**
 * Preview what a recipe would create (validation + summary) without persisting
 * anything. Pass the same options the apply will use, so the preview shows
 * what that import brings in.
 */
export function previewRecipe(recipe: RecipeData, options: RecipeImportOptions = {}): Promise<PreviewResult> {
  return api.post<PreviewResult>('/recipes/preview', { ...recipe, ...options })
}

/**
 * Apply the recipe. Returns an import-job snapshot — the backend creates a
 * RecipeImportJob row, dispatches a task, and returns the job state.
 *
 * When the task strategy is synchronous (current SaaS default), the snapshot
 * is already terminal on first response. Under an async strategy, the caller
 * polls {@link getRecipeImport} until status reaches `complete` or `failed`.
 */
export function applyRecipe(recipe: RecipeData, options: RecipeImportOptions = {}): Promise<ImportJobSnapshot> {
  return api.post<ImportJobSnapshot>('/recipes/apply', { ...recipe, ...options })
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
  /** Rows per stanza. A stanza this edition or plan doesn't export is absent. */
  sizes: Partial<Record<string, number>>
}

/** One record an export left out of the file on purpose, with the server's reason code. */
export interface ExportSkippedEntry {
  id: number
  name: string
  reason: string
}

export interface ExportResponse {
  success: boolean
  recipe: RecipeData
  /** What the export left out, by stanza. */
  skipped?: Partial<Record<string, ExportSkippedEntry[]>>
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
export function exportRecipe(include: string[] = []): Promise<ExportResponse> {
  const params: Record<string, string> = {}
  if (include.length > 0) params.include = include.join(',')
  return api.get<ExportResponse>('/recipes/export', params)
}
