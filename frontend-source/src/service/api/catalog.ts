import { api } from './client'
import type { RecipeData } from './recipes'

/**
 * The recipe catalog API — the data source for the first-run recipe browser.
 *
 * The browser fetches the full catalog from the Siren backend, which proxies
 * Beacon's public catalog and annotates each recipe with whether it `fits` the
 * current store plus the store's active integrations and capabilities. Applying
 * a recipe reuses the existing {@link applyRecipe} flow: the browser patches the
 * recipe `payload` with the merchant's field values and POSTs it to
 * /recipes/apply — no Beacon handoff, since this server both sends and receives.
 */

/** The four store capabilities a recipe can require. */
export type Capability = 'checkout' | 'subscription' | 'course' | 'form'

/** Program-type cluster a recipe belongs to. */
export type ClusterId =
  | 'affiliate'
  | 'referral'
  | 'loyalty'
  | 'sales'
  | 'partner'
  | 'creator'
  | 'leadgen'

/** Business outcome a recipe drives. */
export type GoalId = 'sales' | 'reach' | 'retention' | 'leadgen'

/** Lowest Siren plan a recipe can run on. */
export type TierId = 'lite' | 'essentials' | 'plus' | 'pro'

export type Difficulty = 'beginner' | 'intermediate' | 'advanced'

/** A field the merchant tweaks before applying (patched into the payload). */
export interface CatalogCustomizableField {
  /** Dot path into the recipe payload, e.g. "programs.affiliate.incentiveArgs.transactionPercent". */
  path: string
  label: string
  type: 'number' | 'string' | 'select'
  default: string | number
  min?: number
  max?: number
  options?: { label: string; value: string | number }[]
  suffix?: string
  /** Multiply the input before patching (e.g. 100 to convert dollars → cents). */
  multiplier?: number
  description?: string
}

/** What a recipe creates, for the "What this creates" display. */
export interface CatalogCreates {
  programs: string[]
  groups: string[]
  distributors: string[]
}

/** Quick-verdict snapshot — the structured "does this fit me" fast answer. */
export interface RecipeSnapshot {
  bestFor: string
  mainGoal: string
  partners: string
  actionsTracked: string
  rewardsSupported: string
  startingPoint?: string
}

/** A field a consumer renders to configure an add-on once it is toggled on. */
export interface EnhancementField {
  path: string
  label: string
  type: 'number' | 'string'
  default: string | number
  min?: number
  max?: number
  suffix?: string
  multiplier?: number
  description?: string
}

/** An optional capability that unlocks above the recipe's base tier. */
export interface RecipeEnhancement {
  key: string
  label: string
  /** What adding it does. */
  adds: string
  tier: string
  tierLabel: string
  /** Extra fields this add-on introduces when toggled on (empty for most). */
  fields?: EnhancementField[]
}

/** A mechanically-similar recipe, with the rule that separates it from this one. */
export interface SimilarProgram {
  slug: string
  title: string
  url?: string
  difference: string
  chooseWhen: string
}

/** A recipe-specific prose section beyond the constant What/Who/How. */
export interface RecipeExtraSection {
  heading: string
  body: string
  position?: 'afterIntro' | 'end'
}

/** The program landing-page block authored for richer recipes. */
export interface RecipeProgramBlock {
  category?: string
  primaryKeyword?: string
  snapshot?: RecipeSnapshot
  howItWorks?: { intro?: string; steps: { title: string; description: string }[] }
  similarPrograms?: SimilarProgram[]
}

/** A single catalog recipe as returned by GET /recipes/catalog. */
export interface CatalogRecipe {
  id: number
  slug: string
  title: string
  description: string
  cardDescription?: string
  buyerQuestion?: string
  type: ClusterId
  goal: GoalId
  requiredFeatures: Capability[]
  integrations: string[]
  audiences?: string[]
  difficulty: Difficulty
  /** Lowest plan the recipe runs on. Normalized to the tier id; the human label
   * and the reasons it needs that tier are in {@link tierLabel}/{@link tierReasons}. */
  tier: TierId
  /** Human tier label from the catalog (e.g. "Siren Lite (Free)"). */
  tierLabel?: string
  /** Why the recipe needs its tier (payload features that pushed it up). */
  tierReasons?: string[]
  /**
   * Set by the server when this install's plan does not cover something the
   * recipe actually uses: the tier that would clear every plan gap it hits.
   * Authoritative for locking the recipe — unlike {@link tier}, which is the
   * catalog's own positioning and can disagree with what the install can run.
   */
  requiredPlan?: TierId
  popular: boolean
  /**
   * Pays on a recurring/scheduled basis (distribution pool, loyalty credit, or
   * ongoing revenue share). The "Customer retention" goal facet matches these
   * in addition to recipes whose primary goal is retention.
   */
  recurring?: boolean
  /**
   * Authored explainer copy keyed by construct name (program / group /
   * distributor) describing that construct's role in the overall recipe. Used by
   * the detail-page drawers to fortify multi-construct recipes. Optional — single
   * constructs fall back to the payload description.
   */
  constructNotes?: Record<string, string>
  /** "What this recipe does" — the lead explainer prose (markdown). */
  whatItDoes?: string
  /** "How it works" — the mechanics prose (markdown), with inline doc links. */
  mechanics?: string
  /** "Who it's for" bullets. */
  useCases?: string[]
  /** Recipe-specific prose sections, positioned around the constant ones. */
  extraSections?: RecipeExtraSection[]
  /** Optional capabilities that unlock above the recipe's base tier. */
  enhancements?: RecipeEnhancement[]
  /** The program landing-page block (snapshot, how-it-works, similar programs). */
  program?: RecipeProgramBlock
  /** Frequently asked questions, rendered as a Q&A section on the detail page. */
  faqs?: { question: string; answer: string }[]
  /** Free-form tags, rendered as chips on the detail page. */
  tags?: string[]
  customizableFields: CatalogCustomizableField[]
  creates: CatalogCreates
  /**
   * The full recipe JSON, applied directly via /recipes/apply. The backend
   * returns it as an opaque JSON string (so response interceptors don't re-key
   * the nested program maps); the mock returns it as an object. Use
   * {@link buildApplyPayload}, which accepts either.
   */
  payload: RecipeData | string
  url?: string
  /**
   * Whether the recipe applies cleanly to this store — the backend runs the
   * same validation the apply endpoint uses, so `fits` predicts apply success.
   */
  fits: boolean
  /**
   * When `fits` is false, plain-English capabilities the recipe needs that the
   * store doesn't have active (e.g. a coupon/forms integration).
   */
  unmetRequirements?: string[]
}

/** The current store's context, used by the "Works with my setup" facet. */
export interface CatalogStore {
  integrations: { id: string; name: string }[]
  capabilities: Capability[]
}

export interface RecipeCatalogResponse {
  success: boolean
  recipes: CatalogRecipe[]
  store: CatalogStore
}

/**
 * The catalog record as Beacon now serves it: `tier` is an object and the
 * created constructs come as `whatsIncluded` rather than `creates`. We normalize
 * these at the boundary so the rest of the app keeps working with a flat
 * `tier` string and a `creates` summary.
 */
type RawCatalogRecipe = Omit<CatalogRecipe, 'tier' | 'creates'> & {
  tier: TierId | { tier: TierId; label?: string; reasons?: string[] }
  creates?: CatalogCreates
  whatsIncluded?: {
    programs?: { name?: string }[]
    programGroups?: { name?: string }[]
    distributors?: { name?: string }[]
  }
}

function names(items?: { name?: string }[]): string[] {
  return (items ?? []).map((i) => i?.name ?? '').filter(Boolean)
}

/** Flatten the catalog record's `tier` object and backfill `creates`. */
function normalizeRecipe(raw: RawCatalogRecipe): CatalogRecipe {
  const tierObj = typeof raw.tier === 'object' && raw.tier !== null ? raw.tier : null
  const wi = raw.whatsIncluded
  return {
    ...(raw as unknown as CatalogRecipe),
    tier: (tierObj ? tierObj.tier : raw.tier) as TierId,
    tierLabel: tierObj?.label,
    tierReasons: tierObj?.reasons,
    creates:
      raw.creates ?? {
        programs: names(wi?.programs),
        groups: names(wi?.programGroups),
        distributors: names(wi?.distributors),
      },
  }
}

/**
 * Fetch the full recipe catalog plus the current store's context. The browser
 * facets client-side (for live per-facet counts), so this returns everything in
 * one call. Catalog records are normalized to the app's flat shape.
 */
export async function fetchRecipeCatalog(): Promise<RecipeCatalogResponse> {
  const response = await api.get<{
    success: boolean
    recipes: RawCatalogRecipe[]
    store: CatalogStore
  }>('/recipes/catalog')
  return {
    ...response,
    recipes: (response.recipes ?? []).map(normalizeRecipe),
  }
}
