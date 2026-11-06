import { create } from 'zustand'
import {
  fetchRecipeCatalog,
  type CatalogRecipe,
  type CatalogStore,
  type Capability,
  type ClusterId,
  type GoalId,
} from '@service/api/catalog'
import { ApiRequestError } from '@service/api/client'
import { recipeCopyForPlatform } from '@service/recipes/platform-copy'
import {
  CLUSTERS,
  GOAL_ORDER,
  CAPABILITY_ORDER,
  clusterMeta,
  recipePlanTier,
  tierOrder,
} from '@service/screens/recipes/catalog-taxonomy'

/**
 * The recipe-browser store. Loads the full catalog once, holds the facet
 * selection, and derives the grouped, filtered view (with live per-facet
 * counts) via {@link selectCatalogView} — the same faceting model the design
 * uses: filters AND across facets, OR within a facet, and each facet's option
 * counts ignore that facet's own selection so they stay stable as you refine.
 */

export type CatalogStatus = 'idle' | 'loading' | 'ready' | 'error'

export interface CatalogFacets {
  /** "Works with my setup" — only recipes that fit the active integrations. */
  compatibleOnly: boolean
  /** "Included in my plan" — only recipes at or below the current plan tier. */
  inPlanOnly: boolean
  types: ClusterId[]
  goals: GoalId[]
  requiredFeatures: Capability[]
  integrations: string[]
  query: string
}

export const EMPTY_FACETS: CatalogFacets = {
  compatibleOnly: false,
  inPlanOnly: false,
  types: [],
  goals: [],
  requiredFeatures: [],
  integrations: [],
  query: '',
}

interface RecipeCatalogState {
  status: CatalogStatus
  error: string | null
  recipes: CatalogRecipe[]
  store: CatalogStore
  facets: CatalogFacets
  /**
   * Highest plan tier the current platform includes. SaaS includes everything
   * (pro), so "Included in my plan" passes all recipes; WordPress Lite would set
   * this to the install's tier.
   */
  currentPlanOrder: number

  /** Pass the platform so recipe copy matches where it is shown. */
  load: (options?: { isWordPress?: boolean }) => Promise<void>
  setPlanOrder: (order: number) => void
  toggleCompatible: () => void
  toggleInPlan: () => void
  toggleType: (id: ClusterId) => void
  toggleGoal: (id: GoalId) => void
  toggleFeature: (id: Capability) => void
  toggleIntegration: (id: string) => void
  setQuery: (q: string) => void
  clearFacets: () => void
  reset: () => void
}

function toggle<T>(list: T[], value: T): T[] {
  return list.includes(value) ? list.filter((v) => v !== value) : [...list, value]
}

export const useRecipeCatalogStore = create<RecipeCatalogState>((set, get) => ({
  status: 'idle',
  error: null,
  recipes: [],
  store: { integrations: [], capabilities: [] },
  facets: { ...EMPTY_FACETS },
  currentPlanOrder: tierOrder('pro'),

  async load(options) {
    if (get().status === 'loading') return
    set({ status: 'loading', error: null })
    try {
      const response = await fetchRecipeCatalog()
      // The catalog is written for the WordPress plugin. Any other platform
      // gets the same recipes with the WordPress framing reworded.
      const isWordPress = options?.isWordPress ?? false
      set({
        status: 'ready',
        recipes: (response.recipes ?? []).map((recipe) => recipeCopyForPlatform(recipe, isWordPress)),
        store: response.store ?? { integrations: [], capabilities: [] },
      })
    } catch (err) {
      const message =
        err instanceof ApiRequestError
          ? err.message
          : 'Could not load recipes. Please try again.'
      set({ status: 'error', error: message })
    }
  },

  setPlanOrder: (order) => set({ currentPlanOrder: order }),
  toggleCompatible: () =>
    set((s) => ({ facets: { ...s.facets, compatibleOnly: !s.facets.compatibleOnly } })),
  toggleInPlan: () =>
    set((s) => ({ facets: { ...s.facets, inPlanOnly: !s.facets.inPlanOnly } })),
  toggleType: (id) => set((s) => ({ facets: { ...s.facets, types: toggle(s.facets.types, id) } })),
  toggleGoal: (id) => set((s) => ({ facets: { ...s.facets, goals: toggle(s.facets.goals, id) } })),
  toggleFeature: (id) =>
    set((s) => ({ facets: { ...s.facets, requiredFeatures: toggle(s.facets.requiredFeatures, id) } })),
  toggleIntegration: (id) =>
    set((s) => ({ facets: { ...s.facets, integrations: toggle(s.facets.integrations, id) } })),
  setQuery: (q) => set((s) => ({ facets: { ...s.facets, query: q } })),
  clearFacets: () => set({ facets: { ...EMPTY_FACETS } }),
  reset: () =>
    set({
      status: 'idle',
      error: null,
      recipes: [],
      store: { integrations: [], capabilities: [] },
      facets: { ...EMPTY_FACETS },
    }),
}))

// ---------------------------------------------------------------------------
// Derived view (pure — exported for testing and reuse)
// ---------------------------------------------------------------------------

export interface FacetOption {
  id: string
  label: string
  count: number
  checked: boolean
}

export interface FacetGroupView {
  key: 'goals' | 'types' | 'requiredFeatures' | 'integrations'
  label: string
  options: FacetOption[]
}

export interface QuickFilterView {
  key: 'compatibleOnly' | 'inPlanOnly'
  label: string
  checked: boolean
  count: number
}

export interface RecipeGroupView {
  key: string
  label: string
  recipes: CatalogRecipe[]
}

export interface CatalogView {
  groups: RecipeGroupView[]
  facetGroups: FacetGroupView[]
  quickFilters: QuickFilterView[]
  activeCount: number
  hasActiveFacets: boolean
  resultCount: number
  total: number
  isEmptyCatalog: boolean
  isNoResults: boolean
  /** Curated "Popular starting points" for the cold-start empty state. */
  popularFeatured: CatalogRecipe[]
}

type FacetGroupKey =
  | 'compatibleOnly'
  | 'inPlanOnly'
  | 'types'
  | 'goals'
  | 'requiredFeatures'
  | 'integrations'

const FACET_GROUP_KEYS: FacetGroupKey[] = [
  'compatibleOnly',
  'inPlanOnly',
  'types',
  'goals',
  'requiredFeatures',
  'integrations',
]

/**
 * Whether a recipe belongs to a goal. A recipe matches its own primary goal;
 * additionally, "retention" matches any recurring recipe, because a recurring
 * reward is itself a customer-retention mechanism (the partner keeps earning
 * while the customer stays).
 */
function recipeMatchesGoal(recipe: CatalogRecipe, goal: GoalId): boolean {
  if (goal === 'retention') {
    return recipe.goal === 'retention' || recipe.recurring === true
  }
  return recipe.goal === goal
}

// Search text is the same for a recipe across every keystroke, so build it once
// per recipe object and reuse it. Catalog records are replaced on each fetch, so
// a WeakMap keyed by the record never goes stale.
const searchTextCache = new WeakMap<CatalogRecipe, string>()

function buildSearchText(recipe: CatalogRecipe): string {
  const parts: string[] = [
    recipe.title,
    recipe.buyerQuestion ?? '',
    recipe.cardDescription ?? '',
    recipe.description,
    recipe.type,
    recipe.goal,
    recipe.whatItDoes ?? '',
    recipe.mechanics ?? '',
    ...(recipe.useCases ?? []),
    ...(recipe.tags ?? []),
    ...recipe.integrations,
    ...(recipe.audiences ?? []),
  ]

  for (const section of recipe.extraSections ?? []) {
    parts.push(section.heading, section.body)
  }
  for (const faq of recipe.faqs ?? []) {
    parts.push(faq.question, faq.answer)
  }
  if (recipe.constructNotes) {
    parts.push(...Object.values(recipe.constructNotes))
  }

  const snapshot = recipe.program?.snapshot
  if (snapshot) {
    parts.push(
      snapshot.bestFor,
      snapshot.mainGoal,
      snapshot.partners,
      snapshot.actionsTracked,
      snapshot.rewardsSupported,
      snapshot.startingPoint ?? '',
    )
  }
  for (const similar of recipe.program?.similarPrograms ?? []) {
    parts.push(similar.title, similar.difference, similar.chooseWhen)
  }

  return parts.join(' ').toLowerCase()
}

/** All searchable text for a recipe, including the rich body content. Cached. */
function recipeText(recipe: CatalogRecipe): string {
  const cached = searchTextCache.get(recipe)
  if (cached !== undefined) return cached
  const text = buildSearchText(recipe)
  searchTextCache.set(recipe, text)
  return text
}

function passesGroup(
  recipe: CatalogRecipe,
  group: FacetGroupKey,
  facets: CatalogFacets,
  planOrder: number,
): boolean {
  switch (group) {
    case 'compatibleOnly':
      return !facets.compatibleOnly || recipe.fits
    case 'inPlanOnly':
      return !facets.inPlanOnly || tierOrder(recipePlanTier(recipe)) <= planOrder
    case 'types':
      return facets.types.length === 0 || facets.types.includes(recipe.type)
    case 'goals':
      return facets.goals.length === 0 || facets.goals.some((g) => recipeMatchesGoal(recipe, g))
    case 'requiredFeatures':
      return (
        facets.requiredFeatures.length === 0 ||
        recipe.requiredFeatures.some((f) => facets.requiredFeatures.includes(f))
      )
    case 'integrations':
      return (
        facets.integrations.length === 0 ||
        recipe.integrations.some((i) => facets.integrations.includes(i))
      )
    default:
      return true
  }
}

function passesQuery(recipe: CatalogRecipe, query: string): boolean {
  const q = query.trim().toLowerCase()
  if (q === '') return true
  // Every term must appear somewhere, so "renewal subscription" matches a recipe
  // that mentions both words even if they aren't adjacent.
  const haystack = recipeText(recipe)
  return q.split(/\s+/).every((term) => haystack.includes(term))
}

function rank(a: CatalogRecipe, b: CatalogRecipe): number {
  const popular = (b.popular ? 1 : 0) - (a.popular ? 1 : 0)
  return popular !== 0 ? popular : tierOrder(a.tier) - tierOrder(b.tier)
}

/**
 * Derive the full browser view from the catalog and current facets. Pure so it
 * can be unit-tested and memoized.
 */
export function selectCatalogView(
  recipes: CatalogRecipe[],
  facets: CatalogFacets,
  planOrder: number,
): CatalogView {
  const matches = (recipe: CatalogRecipe): boolean =>
    passesQuery(recipe, facets.query) &&
    FACET_GROUP_KEYS.every((g) => passesGroup(recipe, g, facets, planOrder))

  // Count recipes passing every facet except `skip`, plus an extra predicate —
  // so an option's count reflects what selecting it would yield.
  const countFor = (skip: FacetGroupKey, test: (r: CatalogRecipe) => boolean): number =>
    recipes.filter(
      (r) =>
        passesQuery(r, facets.query) &&
        FACET_GROUP_KEYS.every((g) => g === skip || passesGroup(r, g, facets, planOrder)) &&
        test(r),
    ).length

  const filtered = recipes.filter(matches)

  const activeCount =
    (facets.compatibleOnly ? 1 : 0) +
    (facets.inPlanOnly ? 1 : 0) +
    facets.types.length +
    facets.goals.length +
    facets.requiredFeatures.length +
    facets.integrations.length
  const hasActiveFacets = activeCount > 0

  // Recommended row: only when nothing is narrowing the view.
  const showRecommended = !hasActiveFacets && facets.query.trim() === ''
  const recommended = showRecommended
    ? recipes.filter((r) => r.fits).slice().sort(rank).slice(0, 4)
    : []
  const recommendedIds = new Set(recommended.map((r) => r.id))

  const clusterSource = showRecommended
    ? filtered.filter((r) => !recommendedIds.has(r.id))
    : filtered

  const clusterGroups: RecipeGroupView[] = CLUSTERS.map((cluster) => {
    const items = clusterSource
      .filter((r) => r.type === cluster.id)
      .slice()
      .sort((a, b) => Number(b.fits) - Number(a.fits) || (b.popular ? 1 : 0) - (a.popular ? 1 : 0))
    return { key: cluster.id, label: cluster.label, recipes: items }
  })
    .filter((g) => g.recipes.length > 0)
    .sort(
      (a, b) =>
        Number(b.recipes.some((r) => r.fits)) - Number(a.recipes.some((r) => r.fits)),
    )

  const groups: RecipeGroupView[] = [
    ...(recommended.length
      ? [{ key: 'recommended', label: 'Recommended for your store', recipes: recommended }]
      : []),
    ...clusterGroups,
  ]

  // Facet option lists, each present in the catalog, with own-group-excluded counts.
  const present = <T extends string>(values: T[]): T[] => Array.from(new Set(values))

  const goalOptions: FacetOption[] = GOAL_ORDER.filter((g) =>
    recipes.some((r) => recipeMatchesGoal(r, g)),
  ).map((g) => ({
    id: g,
    label: g,
    checked: facets.goals.includes(g),
    count: countFor('goals', (r) => recipeMatchesGoal(r, g)),
  }))

  const typeOptions: FacetOption[] = CLUSTERS.filter((c) =>
    recipes.some((r) => r.type === c.id),
  ).map((c) => ({
    id: c.id,
    label: c.label,
    checked: facets.types.includes(c.id),
    count: countFor('types', (r) => r.type === c.id),
  }))

  const featureOptions: FacetOption[] = CAPABILITY_ORDER.filter((cap) =>
    recipes.some((r) => r.requiredFeatures.includes(cap)),
  ).map((cap) => ({
    id: cap,
    label: cap,
    checked: facets.requiredFeatures.includes(cap),
    count: countFor('requiredFeatures', (r) => r.requiredFeatures.includes(cap)),
  }))

  const integrationCounts = new Map<string, number>()
  recipes.forEach((r) => r.integrations.forEach((i) => integrationCounts.set(i, (integrationCounts.get(i) ?? 0) + 1)))
  const integrationOptions: FacetOption[] = present([...integrationCounts.keys()])
    .sort((a, b) => (integrationCounts.get(b) ?? 0) - (integrationCounts.get(a) ?? 0) || a.localeCompare(b))
    .map((slug) => ({
      id: slug,
      label: slug,
      checked: facets.integrations.includes(slug),
      count: countFor('integrations', (r) => r.integrations.includes(slug)),
    }))

  const facetGroups: FacetGroupView[] = [
    { key: 'goals' as const, label: 'Goal', options: goalOptions },
    { key: 'types' as const, label: 'Type', options: typeOptions },
    { key: 'requiredFeatures' as const, label: 'Required features', options: featureOptions },
    { key: 'integrations' as const, label: 'Integrations', options: integrationOptions },
  ].filter((g) => g.options.length > 0)

  const quickFilters: QuickFilterView[] = [
    {
      key: 'compatibleOnly',
      label: 'Works with my setup',
      checked: facets.compatibleOnly,
      count: countFor('compatibleOnly', (r) => r.fits),
    },
    {
      key: 'inPlanOnly',
      label: 'Included in my plan',
      checked: facets.inPlanOnly,
      count: countFor('inPlanOnly', (r) => tierOrder(recipePlanTier(r)) <= planOrder),
    },
  ]

  const popularFeatured = recipes
    .filter((r) => r.popular && r.tier === 'lite')
    .slice()
    .sort((a, b) => Number(b.fits) - Number(a.fits))

  return {
    groups,
    facetGroups,
    quickFilters,
    activeCount,
    hasActiveFacets,
    resultCount: filtered.length,
    total: recipes.length,
    isEmptyCatalog: recipes.length === 0,
    isNoResults: recipes.length > 0 && filtered.length === 0,
    popularFeatured,
  }
}

/** Convenience: the cluster icon/label for a recipe, for card rendering. */
export function recipeCluster(recipe: CatalogRecipe) {
  return clusterMeta(recipe.type)
}
