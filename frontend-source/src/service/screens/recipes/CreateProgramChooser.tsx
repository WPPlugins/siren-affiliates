import { useEffect } from 'react'
import { Wand2, Library, ArrowRight, Bot, Clock } from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import { useRecipeCatalogStore } from '@service/stores/recipeCatalog'
import { usePlatform } from '@service/contexts/platform'

/**
 * The "how do you want to create this?" chooser. Two paths: build from a blank
 * canvas, or start from a ready-made recipe. Shown both inline (the empty
 * state) and inside the {@link CreateProgramSplash} dialog (the "Add" button).
 *
 * The AI "describe what you want" path is shown as a disabled "coming soon"
 * card — the feature isn't built yet.
 */
export function CreateProgramChooser({
  kind,
  onBlank,
  onBrowse,
}: {
  kind: 'programs' | 'distributors'
  onBlank: () => void
  onBrowse: () => void
}) {
  const { translate } = useTranslation()
  const { status, recipes, load } = useRecipeCatalogStore()
  const { isWordPress, capabilities } = usePlatform()
  const canBrowseRecipes = capabilities.recipeExport === true

  // Pull the catalog so we can show how many recipes are on offer; cheap + cached.
  useEffect(() => {
    if (canBrowseRecipes && status === 'idle') void load({ isWordPress })
  }, [canBrowseRecipes, status, load, isWordPress])

  const noun = kind === 'distributors' ? translate('distributor') : translate('program')
  const recipeCount = recipes.length

  return (
    <div className="grid gap-4 sm:grid-cols-3">
      <ChooserCard
        icon={Wand2}
        title={translate('Start from scratch')}
        description={`${translate('Build a custom')} ${noun} ${translate('from a blank canvas. You control every rule.')}`}
        onClick={onBlank}
      />
      {canBrowseRecipes && (
        <ChooserCard
          icon={Library}
          title={translate('Browse ready-made recipes')}
          description={
            recipeCount > 0
              ? `${recipeCount} ${translate('proven setups for affiliate, referral, rewards, and more. Apply one in a single step. Tune it later.')}`
              : translate('Proven setups for affiliate, referral, rewards, and more. Apply one in a single step. Tune it later.')
          }
          cta={translate('Browse recipes')}
          onClick={onBrowse}
        />
      )}
      <ChooserCard
        icon={Bot}
        title={translate('Describe what you want')}
        description={translate(
          'Tell Beacon in plain language and let your AI draft a custom recipe you review and apply like any other.',
        )}
        comingSoon
      />
    </div>
  )
}

function ChooserCard({
  icon: Icon,
  title,
  description,
  cta,
  onClick,
  comingSoon,
}: {
  icon: LucideIcon
  title: string
  description: string
  cta?: string
  onClick?: () => void
  comingSoon?: boolean
}) {
  const { translate } = useTranslation()

  if (comingSoon) {
    return (
      <div
        aria-disabled="true"
        className="flex cursor-not-allowed flex-col rounded-xl border border-dashed bg-card p-6 text-left opacity-70"
      >
        <span className="mb-4 flex h-11 w-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
        <div className="flex items-center gap-2">
          <h3 className="text-base font-medium text-muted-foreground">{title}</h3>
          {/* Matches the "soon" pill on the Siren website (amber, dashed). */}
          <span className="inline-flex items-center gap-1 whitespace-nowrap rounded-full border border-dashed border-amber-400/40 bg-amber-400/[0.07] px-2 py-0.5 text-[0.7rem] font-medium text-amber-400">
            <Clock className="h-3 w-3" aria-hidden="true" />
            {translate('Soon')}
          </span>
        </div>
        <p className="mt-2 flex-1 text-sm leading-relaxed text-muted-foreground">{description}</p>
      </div>
    )
  }

  return (
    <div
      role="button"
      tabIndex={0}
      onClick={onClick}
      onKeyDown={(e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault()
          onClick?.()
        }
      }}
      className={cn(
        'flex cursor-pointer flex-col rounded-xl border bg-card p-6 text-left transition-all',
        'hover:-translate-y-0.5 hover:border-primary/50 hover:shadow-md',
        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
      )}
    >
      <span className="mb-4 flex h-11 w-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
        <Icon className="h-5 w-5" aria-hidden="true" />
      </span>
      <h3 className="text-base font-medium">{title}</h3>
      <p className="mt-2 flex-1 text-sm leading-relaxed text-muted-foreground">{description}</p>
      {cta && (
        <span className="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-primary">
          {cta}
          <ArrowRight className="h-4 w-4" aria-hidden="true" />
        </span>
      )}
    </div>
  )
}
