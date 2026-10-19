import { Check, Lock } from 'lucide-react'
import type { CatalogRecipe } from '@service/api/catalog'
import { Card } from '@service/components/ui'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import { usePlatform } from '@service/contexts/platform'
import { recipeCluster } from '@service/stores/recipeCatalog'
import {
  DIFFICULTY_LABELS,
  CAPABILITY_LABELS,
  recipePlanBadge,
  tierBadgeClass,
} from './catalog-taxonomy'

const difficultyDotColor: Record<string, string> = {
  beginner: 'bg-emerald-500',
  intermediate: 'bg-amber-500',
  advanced: 'bg-rose-500',
}

/**
 * A single recipe card: cluster icon, tier pill, title, the recipe excerpt, a
 * difficulty dot, and a fit pill. The excerpt is the recipe's cardDescription
 * (falling back to its description), matching the recipe cards on the website.
 */
export function RecipeCard({
  recipe,
  onClick,
}: {
  recipe: CatalogRecipe
  onClick: () => void
}) {
  const { translate } = useTranslation()
  const { isWordPress } = usePlatform()
  const cluster = recipeCluster(recipe)
  const Icon = cluster.icon
  const excerpt = recipe.cardDescription || recipe.description
  // WordPress names the recipe's tier. Siren Cloud names a plan only when it
  // is above Essentials, the plan every Cloud org has.
  const planBadge = recipePlanBadge(recipe, { isWordPress })
  const difficultyLabel = DIFFICULTY_LABELS[recipe.difficulty] ?? recipe.difficulty
  const missingFeature = recipe.requiredFeatures[0]
  // The server already decided this, from what the recipe uses rather than
  // from the tier the catalog markets it as.
  const exceedsPlan = recipe.requiredPlan !== undefined

  return (
    <Card
      role="button"
      tabIndex={0}
      onClick={onClick}
      onKeyDown={(e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault()
          onClick()
        }
      }}
      className="group flex h-full cursor-pointer flex-col gap-3 p-4 transition-colors hover:border-primary/50 hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      data-testid="recipe-card"
    >
      <div className="flex items-start justify-between gap-2">
        <span className="flex h-9 w-9 items-center justify-center rounded-md bg-primary/10 text-primary">
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
        {planBadge && (
          <span
            className={cn(
              'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium',
              exceedsPlan
                ? tierBadgeClass(planBadge.tier)
                : 'bg-muted text-muted-foreground',
            )}
            data-testid="recipe-plan-badge"
          >
            {exceedsPlan && <Lock className="h-3 w-3" aria-hidden="true" />}
            {translate(planBadge.label)}
          </span>
        )}
      </div>

      <div className="space-y-1">
        <h3 className="text-sm font-semibold leading-snug">{recipe.title}</h3>
        <p className="line-clamp-3 text-sm text-muted-foreground">{excerpt}</p>
      </div>

      <div className="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1.5 pt-1">
        <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
          <span
            className={cn('h-2 w-2 rounded-full', difficultyDotColor[recipe.difficulty] ?? 'bg-muted-foreground')}
            aria-hidden="true"
          />
          {translate(difficultyLabel)}
        </span>

        {recipe.fits ? (
          <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
            <Check className="h-3 w-3" aria-hidden="true" />
            {translate('Works with your setup')}
          </span>
        ) : (
          missingFeature && (
            <span className="inline-flex items-center text-xs text-muted-foreground">
              {translate('Needs')} {translate(CAPABILITY_LABELS[missingFeature] ?? missingFeature)}
            </span>
          )
        )}
      </div>
    </Card>
  )
}
