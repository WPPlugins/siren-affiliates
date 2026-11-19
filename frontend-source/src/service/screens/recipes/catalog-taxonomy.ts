import {
  Link2,
  Share2,
  Gift,
  BadgeCheck,
  Handshake,
  Feather,
  Target,
  type LucideIcon,
} from 'lucide-react'
import type {
  Capability,
  CatalogCustomizableField,
  CatalogRecipe,
  ClusterId,
  EnhancementField,
  GoalId,
  RecipeEnhancement,
  TierId,
} from '@service/api/catalog'
import { cloudPlanBadge, cloudPlanLabel } from '@service/lib/cloudPlans'
import type { RecipeData } from '@service/api/recipes'
import { incentiveConfigAsNumbers } from '@core/utils/money'
import { applyEnhancementPatch, type EnhancementKey } from '@service/recipes/enhancements'
import { rewriteDescribedValues } from '@service/recipes/describedValues'
import type { DistributorCondition } from '@core/types/distributor'
import { SCORE_TOTAL_POOL_RESOLVER } from '@core/types/distributor-shared'
import { namesList } from '@service/i18n/text'
import { conditionRules } from '@service/utils/distributor-bonus-words'

/**
 * Display metadata for the recipe browser's facets and groupings. The clusters,
 * goals, and capability labels mirror the design's program-type model so the
 * browser reads the same way the recipes were authored.
 */

export interface ClusterMeta {
  id: ClusterId
  label: string
  blurb: string
  icon: LucideIcon
}

/** Program-type clusters, in display order. */
export const CLUSTERS: ClusterMeta[] = [
  { id: 'affiliate', label: 'Affiliate Programs', blurb: 'Collaborators share a link or code and earn on the sales they drive.', icon: Link2 },
  { id: 'referral', label: 'Referral Programs', blurb: 'Reward customers and collaborators for sending new business your way.', icon: Share2 },
  { id: 'loyalty', label: 'Customer Rewards', blurb: 'Give credit back on every purchase. No referral link required.', icon: Gift },
  { id: 'sales', label: 'Sales Team Commissions', blurb: 'Pay your own reps and managers on the deals they close.', icon: BadgeCheck },
  { id: 'partner', label: 'Partners & Revenue Share', blurb: 'Split revenue with vendors, resellers, and strategic partners.', icon: Handshake },
  { id: 'creator', label: 'Creators & Royalties', blurb: 'Pay creators, instructors, and authors when their work sells.', icon: Feather },
  { id: 'leadgen', label: 'Lead Generation', blurb: 'Pay a flat bounty for every qualified lead a collaborator sends.', icon: Target },
]

const CLUSTER_BY_ID: Record<ClusterId, ClusterMeta> = CLUSTERS.reduce(
  (acc, cluster) => {
    acc[cluster.id] = cluster
    return acc
  },
  {} as Record<ClusterId, ClusterMeta>,
)

export function clusterMeta(id: ClusterId): ClusterMeta {
  return CLUSTER_BY_ID[id] ?? CLUSTERS[0]
}

/** Goal facet labels. */
export const GOAL_LABELS: Record<GoalId, string> = {
  sales: 'Drive sales',
  reach: 'Brand reach',
  retention: 'Customer retention',
  leadgen: 'Lead generation',
}

/** Display order for the Goal facet. */
export const GOAL_ORDER: GoalId[] = ['sales', 'reach', 'retention', 'leadgen']

/** Required-feature (capability) facet labels. */
export const CAPABILITY_LABELS: Record<Capability, string> = {
  checkout: 'Checkout support',
  subscription: 'Subscription support',
  course: 'Course support',
  form: 'Form support',
}

/** The capabilities a recipe needs that the store doesn't have. */
export function missingCapabilities(recipe: CatalogRecipe, storeCapabilities: Capability[]): Capability[] {
  return recipe.requiredFeatures.filter((capability) => !storeCapabilities.includes(capability))
}

/** Display order for the Required features facet. */
export const CAPABILITY_ORDER: Capability[] = ['checkout', 'subscription', 'course', 'form']

/** Plan tiers — label and ordinal. SaaS treats everything as included. */
export const TIER_LABELS: Record<TierId, string> = {
  lite: 'Free',
  essentials: 'Essentials',
  plus: 'Plus',
  pro: 'Pro',
}

/**
 * The plan's name as the catalog writes it, e.g. "Siren Plus". Beacon ships
 * this label with an add-on's tier; a plan gap the server reports carries only
 * the tier id, so it is built here rather than in each caller.
 */
export function planLabel(tier: TierId): string {
  return `Siren ${TIER_LABELS[tier]}`
}

export const TIER_ORDER: Record<TierId, number> = {
  lite: 0,
  essentials: 1,
  plus: 2,
  pro: 3,
}

export function tierOrder(tier: TierId): number {
  return TIER_ORDER[tier] ?? 0
}

/**
 * Outlined per-tier badge classes, mirroring the website's recipe-page palette
 * (lite=emerald, essentials=amber, plus=sky, pro=purple). Opacity-based so the
 * pill reads in both the app's light and dark themes.
 */
const TIER_BADGE_CLASS: Record<string, string> = {
  lite: 'border-emerald-400/50 bg-emerald-400/10 text-emerald-600 dark:text-emerald-300',
  essentials: 'border-amber-400/50 bg-amber-400/10 text-amber-600 dark:text-amber-300',
  plus: 'border-sky-400/50 bg-sky-400/10 text-sky-600 dark:text-sky-300',
  pro: 'border-purple-400/50 bg-purple-400/10 text-purple-600 dark:text-purple-300',
}

/** Class string for a tier badge — an outlined, color-coded pill. */
export function tierBadgeClass(tier: string): string {
  return TIER_BADGE_CLASS[tier] ?? TIER_BADGE_CLASS.essentials
}

/** Which platform a plan label is for. WordPress is the default. */
export interface PlanLabelOptions {
  isWordPress?: boolean
}

/**
 * The plan name a recipe's tier shows as on this platform: the WordPress tier
 * ("Free", "Essentials") inside WordPress, and the Siren Cloud plan that
 * covers it in Siren Cloud, where Lite has no plan of its own.
 */
export function tierPlanName(tier: TierId, { isWordPress = true }: PlanLabelOptions = {}): string {
  if (isWordPress) return TIER_LABELS[tier] ?? tier
  return cloudPlanLabel(tier) ?? tier
}

/** The plan that governs whether this install can use the recipe. */
export function recipePlanTier(recipe: Pick<CatalogRecipe, 'tier' | 'requiredPlan'>): TierId {
  return recipe.requiredPlan ?? recipe.tier
}

/**
 * The plan pill on a recipe card or detail header, or null when none should
 * show.
 *
 * WordPress names the plan that governs this install, preferring the server's
 * authoritative required plan over the catalog tier. Siren Cloud names a plan
 * only when it matters to the org: the plan the server says the recipe needs,
 * or a tier above Essentials. Every Cloud plan includes Essentials, so a pill
 * for it, or for Lite, would say nothing.
 */
export function recipePlanBadge(
  recipe: Pick<CatalogRecipe, 'tier' | 'requiredPlan'>,
  { isWordPress = true }: PlanLabelOptions = {},
): { tier: TierId; label: string } | null {
  if (isWordPress) {
    const tier = recipePlanTier(recipe)
    return { tier, label: TIER_LABELS[tier] ?? tier }
  }
  if (recipe.requiredPlan) {
    return { tier: recipe.requiredPlan, label: cloudPlanLabel(recipe.requiredPlan) ?? recipe.requiredPlan }
  }
  const label = cloudPlanBadge(recipe.tier)
  return label ? { tier: recipe.tier, label } : null
}

/**
 * The plan pill on an optional add-on, or null when none should show. Inside
 * WordPress it is the catalog's own label ("Siren Plus"). In Siren Cloud an
 * add-on every plan includes gets no pill.
 */
export function addonPlanBadge(
  addon: Pick<RecipeEnhancement, 'tier' | 'tierLabel'>,
  { isWordPress = true }: PlanLabelOptions = {},
): string | null {
  if (isWordPress) return addon.tierLabel
  const label = cloudPlanBadge(addon.tier)
  return label ? `Siren ${label}` : null
}

export const DIFFICULTY_LABELS: Record<string, string> = {
  beginner: 'Beginner',
  intermediate: 'Intermediate',
  advanced: 'Advanced',
}

/** Friendly names for the known integration slugs; unknowns are title-cased. */
export const INTEGRATION_LABELS: Record<string, string> = {
  woocommerce: 'WooCommerce',
  'easy-digital-downloads': 'Easy Digital Downloads',
  'gravity-forms': 'Gravity Forms',
  lifterlms: 'LifterLMS',
  learndash: 'LearnDash',
  'north-commerce': 'North Commerce',
  'ninja-forms': 'Ninja Forms',
}

export function integrationLabel(slug: string): string {
  return (
    INTEGRATION_LABELS[slug] ??
    slug.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
  )
}

/** Friendly names for audience slugs. */
export const AUDIENCE_LABELS: Record<string, string> = {
  'online-stores': 'Online stores',
  products: 'Product sellers',
  agencies: 'Agencies',
  marketplaces: 'Marketplaces',
  educators: 'Educators & course creators',
}

export function audienceLabel(slug: string): string {
  return (
    AUDIENCE_LABELS[slug] ??
    slug.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
  )
}

/**
 * The "Choose this if / Skip this if" fit guidance for the detail page. Derived
 * from the program-type cluster and plan so it stays accurate for every recipe
 * without per-recipe authoring.
 */
export function recipeFitReasons(recipe: CatalogRecipe): { chooseIf: string; skipIf: string } {
  const cluster = clusterMeta(recipe.type)
  return {
    chooseIf: cluster.blurb,
    skipIf:
      recipe.tier && recipe.tier !== 'lite'
        ? 'You want to stay on a simpler, single-program setup for now.'
        : `You need a fundamentally different reward model than ${cluster.label.toLowerCase()}.`,
  }
}

/** The concrete things a merchant does after applying — generic but true for any recipe. */
export function deriveAfterApplySteps(recipe: CatalogRecipe): string[] {
  const features = recipe.requiredFeatures ?? []
  const trackingStep = features.includes('form')
    ? 'Place the lead form on the pages where it should collect submissions.'
    : features.includes('course')
      ? 'Assign the courses or products whose sales should reward their owner.'
      : 'Add each collaborator and share their referral link or coupon code.'
  return [
    'Add the collaborators who should earn. Only people you place on the program get paid.',
    trackingStep,
    'Review and approve payouts on your own schedule. Nothing pays out automatically.',
  ]
}

// ---------------------------------------------------------------------------
// Constructs a recipe creates (programs / groups / distributors), parsed from
// the recipe payload for the detail-page drawers. Each construct carries the
// props for the matching Siren flow diagram — the same components the program
// and group view screens render — plus any authored role note.
// ---------------------------------------------------------------------------

const POOL_RESOLVER_LABELS: Record<string, string> = {
  performanceSharedPool: 'By performance score',
  evenlySharedPool: 'Split evenly',
  topScoreWins: 'To the top performer',
  revenueSinceLastDistribution: 'Revenue since the last payout',
  [SCORE_TOTAL_POOL_RESOLVER]: 'The scores added up',
}

/**
 * Who a recipe's distributor pays, as words that follow its label. A recipe
 * doesn't say whether the scores are money, so a score bound names no amount.
 */
function conditionsWords(conditions: DistributorCondition[] | undefined): string | null {
  const translate = (text: string) => text
  const rules = conditionRules(Array.isArray(conditions) ? conditions : [], undefined, { translate, translatePlural: (singular, plural, count) => (count === 1 ? singular : plural) })
  return rules.length > 0 ? namesList(rules, translate) : null
}

const DISTRIBUTION_RESOLVER_LABELS: Record<string, string> = {
  topScoreWins: 'Top score wins',
  performanceSharedPool: 'Performance-weighted split',
  evenlySharedPool: 'Even split',
}

/**
 * The conversion types the apply step derives for a program from its incentive
 * type. The flow diagram needs these to render the commission step (without them
 * it shows an authoring "select a conversion type" prompt). Sale-based incentives
 * credit initial + recurring revenue; lead bounties credit leads. Mirrors what a
 * created program actually carries.
 */
function deriveConversionTypes(incentiveType?: string): string[] {
  if (incentiveType === 'leadFixed') return ['lead']
  return ['sale', 'renewal']
}

/**
 * A program's incentiveArgs with its fixed payouts read as numbers. They stay
 * stored amounts, as the recipe payload and the API hold them. The diagram is
 * handed a formatter for the program's currency. The percentage field is left
 * untouched.
 */
function toDisplayConfig(args?: Record<string, number>): Record<string, number> | undefined {
  if (!args) return undefined
  return incentiveConfigAsNumbers(args)
}

/** The symbol, or failing that the code, of a currency the recipe itself defines. */
function recipeCurrencyLabel(units: string | undefined, currencies: Record<string, PayloadCurrency>): string | undefined {
  if (!units) return undefined

  const entry = Object.entries(currencies).find(([key, currency]) => (currency?.code ?? key) === units)
  if (!entry) return undefined

  return entry[1]?.symbol?.trim() || units
}

/** Whether the recipe writes its own currency's symbol before the amount. */
function recipeCurrencyLeads(units: string | undefined, currencies: Record<string, PayloadCurrency>): boolean {
  if (!units) return false

  return Object.entries(currencies).some(([key, currency]) => (currency?.code ?? key) === units && currency?.symbolPosition === 'before')
}

/** The props the program flow diagram needs, derived from a recipe program. */
export interface ProgramDiagramProps {
  engagementTypes: string[]
  /** Names for triggers the recipe brings, such as `customEvent:comment`, which no registry knows yet. */
  engagementTypeNames?: Record<string, string>
  resolverType?: string
  incentiveType?: string
  transactionCompilers: string[]
  commissionConfig?: Record<string, number>
  conversionTypes: string[]
  /** The currency code the program pays in. Missing means the org's default currency. */
  units?: string
  /**
   * What to write beside a payout when the recipe brings its own currency,
   * which the org does not have until the recipe is applied: its symbol, or
   * its code.
   */
  unitsLabel?: string
  /** Whether `unitsLabel` goes before the amount, as a currency symbol such as $ does. */
  unitsLabelLeads?: boolean
}

/** The props the program-group flow diagram needs, derived from a recipe group. */
export interface GroupDiagramProps {
  sorterType: string
  programCount: number
  programNames: string[]
}

/** A program/group/distributor a recipe creates, for the detail-page drawers. */
export type RecipeConstruct =
  | {
      kind: 'Program'
      name: string
      description?: string
      roleNote?: string
      program: ProgramDiagramProps
    }
  | {
      kind: 'Program group'
      name: string
      description?: string
      roleNote?: string
      group: GroupDiagramProps
    }
  | {
      /** A distributor, or one of the org's own events the recipe adds. */
      kind: 'Distributor' | 'Event'
      name: string
      description?: string
      roleNote?: string
      specs: { label: string; value: string }[]
    }

interface PayloadProgram {
  name?: string
  description?: string
  incentiveType?: string
  incentiveResolverType?: string
  incentiveArgs?: Record<string, number>
  engagementTypes?: { type?: string }[]
  transactionCompilers?: string[]
  units?: string
}
interface PayloadCustomEvent { name?: string; description?: string }
interface PayloadCurrency { code?: string; name?: string; symbol?: string; symbolPosition?: string }
interface PayloadGroup { name?: string; description?: string; sorter?: string; programs?: string[] }
interface PayloadDistributor {
  name?: string
  description?: string
  distributionResolver?: string
  distributionPoolResolver?: string
  schedule?: unknown[]
  conditions?: DistributorCondition[]
}

function parsePayload(recipe: CatalogRecipe): Record<string, unknown> | null {
  try {
    return typeof recipe.payload === 'string'
      ? (JSON.parse(recipe.payload) as Record<string, unknown>)
      : (recipe.payload as unknown as Record<string, unknown>)
  } catch {
    return null
  }
}

/**
 * The payload to derive previews from: the base recipe payload, or — when the
 * merchant has edited the apply-panel fields — that payload with their values
 * patched in (the same transform apply uses), so previews stay in sync.
 */
function patchedPayload(
  recipe: CatalogRecipe,
  values?: Record<string, string | number>,
): Record<string, unknown> | null {
  if (!values) return parsePayload(recipe)
  try {
    return buildApplyPayload(recipe, values) as unknown as Record<string, unknown>
  } catch {
    return parsePayload(recipe)
  }
}

/**
 * The programs/groups/distributors a recipe creates, with the flow-diagram props
 * (programs/groups) or a spec summary (distributors) derived from the real
 * payload, plus any authored role note. Drives the "What this creates" drawers.
 *
 * Programs and groups reuse the view screens' {@link ProgramFlowDiagram} /
 * {@link ProgramGroupFlowDiagram}. Distributors get a spec summary instead: their
 * recipe payload omits the engagement scoring and revenue share the distributor
 * diagram needs, so that diagram renders an "incomplete" state even for created
 * distributors — misleading in a browse preview.
 *
 * When `values` is provided (the merchant's edits in the apply panel), the
 * constructs are derived from the patched payload via {@link buildApplyPayload},
 * so the previews track the sidebar fields live and show exactly what will apply.
 */
export function parseRecipeConstructs(
  recipe: CatalogRecipe,
  values?: Record<string, string | number>,
): RecipeConstruct[] {
  const payload = patchedPayload(recipe, values)
  if (!payload) return []
  const notes = recipe.constructNotes ?? {}
  const programs = (payload.programs as Record<string, PayloadProgram>) ?? {}
  const recipeCurrencies = (payload.currencies as Record<string, PayloadCurrency>) ?? {}
  const customEvents = (payload.customEvents as Record<string, PayloadCustomEvent>) ?? {}
  const eventNames: Record<string, string> = Object.fromEntries(
    Object.entries(customEvents)
      .filter(([, event]) => event?.name)
      .map(([key, event]) => [`customEvent:${key}`, event.name as string]),
  )
  const out: RecipeConstruct[] = []

  // The org's own events come first: the programs and distributors below use them.
  for (const event of Object.values(customEvents)) {
    if (!event?.name) continue
    out.push({
      kind: 'Event',
      name: event.name,
      description: event.description,
      roleNote: notes[event.name],
      specs: [
        { label: 'Sent by', value: 'Your site, with an API key' },
        { label: 'Credits', value: 'The collaborator each send names' },
        { label: 'If you have one by this name', value: 'Siren uses yours' },
      ],
    })
  }

  for (const p of Object.values(programs)) {
    if (!p?.name) continue
    out.push({
      kind: 'Program',
      name: p.name,
      description: p.description,
      roleNote: notes[p.name],
      program: {
        engagementTypes: (p.engagementTypes ?? []).map((e) => e.type ?? '').filter(Boolean),
        engagementTypeNames: eventNames,
        resolverType: p.incentiveResolverType,
        incentiveType: p.incentiveType,
        // Created programs always include the line-item compiler; default it so
        // the diagram's commission step reads cleanly when a recipe omits it.
        transactionCompilers: p.transactionCompilers?.length ? p.transactionCompilers : ['includeLineItems'],
        commissionConfig: toDisplayConfig(p.incentiveArgs),
        conversionTypes: deriveConversionTypes(p.incentiveType),
        units: p.units,
        unitsLabel: recipeCurrencyLabel(p.units, recipeCurrencies),
        unitsLabelLeads: recipeCurrencyLeads(p.units, recipeCurrencies),
      },
    })
  }

  for (const g of Object.values((payload.programGroups as Record<string, PayloadGroup>) ?? {})) {
    if (!g?.name) continue
    const keys = g.programs ?? []
    out.push({
      kind: 'Program group',
      name: g.name,
      description: g.description,
      roleNote: notes[g.name],
      group: {
        sorterType: g.sorter ?? 'newestBindingWins',
        programCount: keys.length,
        programNames: keys.map((k) => programs[k]?.name ?? k),
      },
    })
  }

  for (const d of Object.values((payload.distributors as Record<string, PayloadDistributor>) ?? {})) {
    if (!d?.name) continue
    const paysOnly = conditionsWords(d.conditions)
    out.push({
      kind: 'Distributor',
      name: d.name,
      description: d.description,
      roleNote: notes[d.name],
      specs: [
        { label: 'Split', value: DISTRIBUTION_RESOLVER_LABELS[d.distributionResolver ?? ''] ?? 'Shared by the group' },
        { label: 'Pool', value: POOL_RESOLVER_LABELS[d.distributionPoolResolver ?? ''] ?? 'Shared revenue' },
        { label: 'Schedule', value: Array.isArray(d.schedule) && d.schedule.length ? 'Recurring' : 'Scheduled' },
        ...(paysOnly ? [{ label: 'Pays only those who', value: paysOnly }] : []),
      ],
    })
  }

  return out
}

/**
 * "Worth knowing before you apply" notes — derived, accurate for any recipe.
 * In Siren Cloud the plan note names a Cloud plan, and only one above
 * Essentials, since every Cloud plan includes Essentials.
 */
export function deriveConsiderations(
  recipe: CatalogRecipe,
  { isWordPress = true }: PlanLabelOptions = {},
): string[] {
  const notes: string[] = []
  if (recipe.recurring) {
    notes.push(
      'Pays on an ongoing, recurring basis. Partners keep earning while the customer stays active. That helps you retain customers.',
    )
  }
  const planName = isWordPress
    ? recipe.tier && recipe.tier !== 'lite'
      ? TIER_LABELS[recipe.tier]
      : null
    : cloudPlanBadge(recipe.tier)
  if (planName) {
    notes.push(`Uses features from the ${planName} plan.`)
  }
  notes.push('Every rate, reward, and rule is editable before you apply and after. Nothing is locked in.')
  return notes
}

/** Set a value at a dot path inside a plain object, creating objects as needed. */
function setAtPath(target: Record<string, unknown>, path: string, value: unknown): void {
  const keys = path.split('.')
  let cursor: Record<string, unknown> = target
  for (let i = 0; i < keys.length - 1; i++) {
    const key = keys[i]
    if (typeof cursor[key] !== 'object' || cursor[key] === null) {
      cursor[key] = {}
    }
    cursor = cursor[key] as Record<string, unknown>
  }
  cursor[keys[keys.length - 1]] = value
}

/** Read the value at a dot path inside a plain object, or undefined. */
function getAtPath(source: Record<string, unknown>, path: string): unknown {
  let cursor: unknown = source
  for (const key of path.split('.')) {
    if (typeof cursor !== 'object' || cursor === null) return undefined
    cursor = (cursor as Record<string, unknown>)[key]
  }
  return cursor
}

/** Hundredths per whole unit, the way Siren stores a fixed money amount. */
const MINOR_UNITS = 100

/**
 * The field with the multiplier its catalog entry left out, if any.
 *
 * Siren stores a fixed money amount in hundredths, and a recipe payload holds
 * it that way: a $25 bounty is 2500. Some catalog fields offer that amount in
 * whole units (default 25, suffix "USD") without saying to multiply by 100,
 * so the typed 25 would be applied as 25 hundredths and pay $0.25. When a
 * number field is labelled with a currency code and the payload holds exactly
 * its default times 100, the field means whole units, and it gets that
 * multiplier. A field that already declares a multiplier keeps its own, so an
 * amount is never scaled twice.
 */
export function withStoredMultiplier<T extends CatalogCustomizableField | EnhancementField>(
  field: T,
  payload: Record<string, unknown>,
): T {
  if (field.multiplier !== undefined || field.type !== 'number') return field
  if (!/^[A-Z]{3}$/.test((field.suffix ?? '').trim())) return field
  const fallback = Number(field.default)
  if (!Number.isFinite(fallback) || fallback === 0) return field
  return getAtPath(payload, field.path) === fallback * MINOR_UNITS ? { ...field, multiplier: MINOR_UNITS } : field
}

/** Coerce a raw input value to the field's type, applying any multiplier. */
export function resolveFieldValue(
  field: CatalogCustomizableField,
  raw: string | number,
): string | number {
  if (field.type === 'number') {
    const numeric = typeof raw === 'number' ? raw : parseFloat(raw)
    let safe = Number.isFinite(numeric) ? numeric : Number(field.default) || 0
    // Honor the field's declared bounds even when the value arrives
    // programmatically (the HTML min/max attributes don't guard submission),
    // so e.g. a 0 typed into a "min 1" percentage can't apply a 0% program.
    if (field.min !== undefined) safe = Math.max(field.min, safe)
    if (field.max !== undefined) safe = Math.min(field.max, safe)
    // A multiplier turns a typed amount into minor units (19.99 x 100). Round it,
    // because 19.99 * 100 is 1998.9999999999998 and the API keeps whole numbers.
    return field.multiplier ? Math.round(safe * field.multiplier) : safe
  }

  // Selects round-trip their values through strings; recover the option's
  // original typed value so a numeric option applies a number, not a string.
  if (field.type === 'select') {
    const option = field.options?.find((o) => String(o.value) === String(raw))
    return option ? option.value : raw
  }

  return raw
}

/**
 * Produce the recipe payload to apply: a deep clone of the catalog recipe's
 * payload with each customizable field patched in at its path. Values are keyed
 * by field `path`. Reuses the existing /recipes/apply contract.
 */
export function buildApplyPayload(
  recipe: CatalogRecipe,
  values: Record<string, string | number>,
): RecipeData {
  // The backend serializes the payload as a JSON string; the mock returns an
  // object. Accept either, then deep-clone so edits don't mutate the catalog.
  const source =
    typeof recipe.payload === 'string'
      ? (JSON.parse(recipe.payload) as Record<string, unknown>)
      : (recipe.payload as unknown as Record<string, unknown>)
  const payload = structuredClone(source)

  for (const field of recipe.customizableFields ?? []) {
    const raw = values[field.path]
    if (raw === undefined || raw === '') {
      continue
    }
    setAtPath(payload, field.path, resolveFieldValue(withStoredMultiplier(field, payload), raw))
  }

  // The descriptions collaborators read promise the values that apply.
  rewriteDescribedValues(payload, recipe.customizableFields ?? [], values)

  return payload as unknown as RecipeData
}

/** A selected add-on plus the fields it exposes once toggled on. */
export interface SelectedAddon {
  key: EnhancementKey
  fields: EnhancementField[]
}

/**
 * Build the apply payload with add-ons, the same transform the website's "Use
 * this recipe" modal runs: base payload → base field values → for each selected
 * add-on, graft its patch then apply its field values. Add-on patches read the
 * base payload, so they run in selection order after the base edits.
 */
export function buildApplyPayloadWithAddons(
  recipe: CatalogRecipe,
  baseValues: Record<string, string | number>,
  addons: SelectedAddon[],
  addonValues: Record<string, string | number>,
): RecipeData {
  const source =
    typeof recipe.payload === 'string'
      ? (JSON.parse(recipe.payload) as Record<string, unknown>)
      : (recipe.payload as unknown as Record<string, unknown>)
  let payload = structuredClone(source)

  for (const field of recipe.customizableFields ?? []) {
    const raw = baseValues[field.path]
    if (raw === undefined || raw === '') continue
    setAtPath(payload, field.path, resolveFieldValue(withStoredMultiplier(field, payload), raw))
  }

  for (const addon of addons) {
    payload = applyEnhancementPatch(payload, addon.key) as Record<string, unknown>
    for (const field of addon.fields) {
      const raw = addonValues[field.path]
      if (raw === undefined || raw === '') continue
      setAtPath(payload, field.path, resolveFieldValue(withStoredMultiplier(field, payload), raw))
    }
  }

  // The descriptions collaborators read promise the values that apply.
  rewriteDescribedValues(payload, recipe.customizableFields ?? [], baseValues)
  for (const addon of addons) rewriteDescribedValues(payload, addon.fields, addonValues)

  return payload as unknown as RecipeData
}
