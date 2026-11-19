import { useEffect, useMemo } from 'react'
import { useNavigate } from 'react-router-dom'
import { ArrowLeft, Search } from 'lucide-react'
import { Link } from '@service/components/Link'
import { FacetFilterRow } from '@service/components/FacetFilterRow'
import {
  useRecipeCatalogStore,
  selectCatalogView,
  type FacetGroupView,
  type QuickFilterView,
} from '@service/stores/recipeCatalog'
import type { CatalogRecipe } from '@service/api/catalog'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Input,
  LoadingSpinner,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import {
  GOAL_LABELS,
  CAPABILITY_LABELS,
  integrationLabel,
  tierOrder,
} from './catalog-taxonomy'
import { RecipeCard } from './RecipeCard'
import { usePlatform } from '@service/contexts/platform'
import type { TierId } from '@service/api/catalog'

/**
 * The first-run recipe browser. Loads the full catalog once, then facets it
 * client-side (so per-facet counts stay live). Two-column: a sticky filter rail
 * on the left, grouped recipe cards on the right. Clicking a card opens the
 * full-page recipe detail, which owns the apply flow.
 *
 * Another flow can host the same browser: with `onPick`, a card hands its
 * recipe back instead of opening the detail page, and `embedded` leaves out
 * the page heading and the link back to Programs. The onboarding wizard uses
 * both. With `leaveOut`, the browser hides the recipes it matches, and its
 * filters count only the rest.
 */
export function RecipeBrowserScreen({
  onPick,
  embedded = false,
  leaveOut,
}: {
  /** Called with the recipe a card was clicked for, instead of opening its detail page. */
  onPick?: (recipe: CatalogRecipe) => void
  /** Leaves out the page heading and the link back to Programs, for use inside another screen. */
  embedded?: boolean
  /** Recipes this host can't use, which the browser does not show or count. */
  leaveOut?: (recipe: CatalogRecipe) => boolean
} = {}) {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const store = useRecipeCatalogStore()
  const {
    status,
    error,
    recipes,
    facets,
    currentPlanOrder,
    load,
    setQuery,
    clearFacets,
    toggleCompatible,
    toggleInPlan,
    toggleType,
    toggleGoal,
    toggleFeature,
    toggleIntegration,
    setPlanOrder,
  } = store

  const { tier: installTier, isWordPress, capabilities } = usePlatform()
  const canBrowseRecipes = capabilities.recipeExport === true

  useEffect(() => {
    if (canBrowseRecipes && status === 'idle') {
      void load({ isWordPress })
    }
  }, [canBrowseRecipes, status, load, isWordPress])

  // The store defaults to the top tier (SaaS includes everything); once the
  // platform reports an install tier (WordPress today), sync it so "Included
  // in my plan" and the recommended sort actually reflect this store's plan
  // instead of always treating every recipe as included.
  useEffect(() => {
    if (installTier) {
      setPlanOrder(tierOrder(installTier as TierId))
    }
  }, [installTier, setPlanOrder])

  const shown = useMemo(() => (leaveOut ? recipes.filter((recipe) => !leaveOut(recipe)) : recipes), [recipes, leaveOut])
  const view = useMemo(
    () => selectCatalogView(shown, facets, currentPlanOrder),
    [shown, facets, currentPlanOrder],
  )

  const onQuickToggle = (key: QuickFilterView['key']) =>
    key === 'compatibleOnly' ? toggleCompatible() : toggleInPlan()

  const onFacetToggle = (groupKey: FacetGroupView['key'], id: string) => {
    switch (groupKey) {
      case 'goals':
        toggleGoal(id as never)
        break
      case 'types':
        toggleType(id as never)
        break
      case 'requiredFeatures':
        toggleFeature(id as never)
        break
      case 'integrations':
        toggleIntegration(id)
        break
    }
  }

  const facetOptionLabel = (groupKey: FacetGroupView['key'], id: string, fallback: string) => {
    switch (groupKey) {
      case 'goals':
        return translate(GOAL_LABELS[id as keyof typeof GOAL_LABELS] ?? fallback)
      case 'requiredFeatures':
        return translate(CAPABILITY_LABELS[id as keyof typeof CAPABILITY_LABELS] ?? fallback)
      case 'integrations':
        return integrationLabel(id)
      case 'types':
      default:
        return translate(fallback)
    }
  }

  if (!canBrowseRecipes) {
    return (
      <Card className="mx-auto max-w-md">
        <CardHeader>
          <CardTitle>{translate('Recipe access required')}</CardTitle>
        </CardHeader>
        <CardContent>
          <p className="text-sm text-muted-foreground">
            {translate('Ask an administrator or platform manager for access to browse recipes.')}
          </p>
        </CardContent>
      </Card>
    )
  }

  if (status === 'loading' || status === 'idle') {
    return (
      <div className="flex items-center justify-center py-24">
        <LoadingSpinner label={translate('Loading recipes…')} />
      </div>
    )
  }

  if (status === 'error') {
    return (
      <Card className="mx-auto max-w-md">
        <CardHeader>
          <CardTitle>{translate('Could not load recipes')}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <p className="text-sm text-muted-foreground">
            {error ?? translate('Something went wrong. Please try again.')}
          </p>
          <Button onClick={() => void load({ isWordPress })}>{translate('Try again')}</Button>
        </CardContent>
      </Card>
    )
  }

  if (embedded && recipes.length === 0) {
    return (
      <Card className="mx-auto max-w-md">
        <CardHeader>
          <CardTitle>{translate('No recipes to show yet')}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <p className="text-sm text-muted-foreground">
            {translate('The recipe list came back empty. Anything you chose is kept.')}
          </p>
          <Button onClick={() => void load({ isWordPress })}>{translate('Try again')}</Button>
        </CardContent>
      </Card>
    )
  }

  return (
    <div className="space-y-6">
      {!embedded && (
        <div className="space-y-2">
          <Link
            to="/programs"
            className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
          >
            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
            {translate('Back to Programs')}
          </Link>
          <h1 className="text-2xl font-semibold">{translate('Browse recipes')}</h1>
          <p className="text-sm text-muted-foreground">
            {translate('Pick a starting point and launch a fully-configured program in a few clicks.')}
          </p>
        </div>
      )}

      <div className="relative max-w-md">
        <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
        <Input
          placeholder={translate('Search recipes…')}
          value={facets.query}
          onChange={(e) => setQuery(e.target.value)}
          className="pl-9"
          aria-label={translate('Search recipes')}
        />
      </div>

      <div className="flex flex-col gap-6 lg:flex-row">
        {/* LEFT rail */}
        <aside className="w-full shrink-0 lg:sticky lg:top-6 lg:w-60 lg:self-start">
          <div className="mb-3 flex items-center justify-between">
            <span className="text-sm font-semibold">
              {translate('Filters')}
              {view.activeCount > 0 && (
                <span className="ml-1.5 text-muted-foreground">({view.activeCount})</span>
              )}
            </span>
            {view.hasActiveFacets && (
              <button
                type="button"
                onClick={clearFacets}
                className="text-xs font-medium text-primary hover:underline"
              >
                {translate('Clear')}
              </button>
            )}
          </div>

          <div className="space-y-1">
            {view.quickFilters.map((qf) => (
              <FacetFilterRow
                key={qf.key}
                label={translate(
                  qf.key === 'compatibleOnly' ? 'Works with my setup' : 'Included in my plan',
                )}
                count={qf.count}
                checked={qf.checked}
                onToggle={() => onQuickToggle(qf.key)}
              />
            ))}
          </div>

          {view.facetGroups.map((group) => (
            <div key={group.key} className="mt-5">
              <p className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                {translate(group.label)}
              </p>
              <div className="space-y-0.5">
                {group.options.map((option) => (
                  <FacetFilterRow
                    key={option.id}
                    label={facetOptionLabel(group.key, option.id, option.label)}
                    count={option.count}
                    checked={option.checked}
                    onToggle={() => onFacetToggle(group.key, option.id)}
                  />
                ))}
              </div>
            </div>
          ))}
        </aside>

        {/* RIGHT main */}
        <div className="min-w-0 flex-1">
          {view.isEmptyCatalog ? (
            <Card className="flex flex-col items-center gap-3 p-12 text-center">
              <p className="text-sm font-medium">{translate('No recipes are available')}</p>
              <p className="text-sm text-muted-foreground">
                {translate('Check again later for new recipes.')}
              </p>
            </Card>
          ) : view.isNoResults ? (
            <Card className="flex flex-col items-center gap-3 p-12 text-center">
              <p className="text-sm font-medium">{translate('No recipes match your filters')}</p>
              <p className="text-sm text-muted-foreground">
                {translate('Try removing a filter or clearing your search.')}
              </p>
              <Button variant="outline" onClick={clearFacets}>
                {translate('Clear filters')}
              </Button>
            </Card>
          ) : (
            <div className="space-y-8">
              {view.groups.map((group) => (
                <section key={group.key}>
                  <div className="mb-3 flex items-baseline gap-2">
                    <h2 className="text-base font-semibold">{translate(group.label)}</h2>
                    <span className="text-sm text-muted-foreground">{group.recipes.length}</span>
                  </div>
                  <div className="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(260px,1fr))]">
                    {group.recipes.map((recipe: CatalogRecipe) => (
                      <RecipeCard
                        key={recipe.id}
                        recipe={recipe}
                        onClick={() => (onPick ? onPick(recipe) : navigate(`/recipes/browse/${recipe.slug}`))}
                      />
                    ))}
                  </div>
                </section>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  )
}
