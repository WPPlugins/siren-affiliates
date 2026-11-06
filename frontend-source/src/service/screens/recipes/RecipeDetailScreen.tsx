import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import {
  ArrowLeft,
  Check,
  Sparkles,
  RefreshCw,
  Minus,
  Layers,
  TrendingUp,
  GitCompare,
  ListChecks,
  Info,
  HelpCircle,
  Gauge,
  Workflow,
  AlertTriangle,
  type LucideIcon,
} from 'lucide-react'
import { Link } from '@service/components/Link'
import type {
  CatalogRecipe,
  RecipeSnapshot,
  RecipeEnhancement,
  SimilarProgram,
} from '@service/api/catalog'
import { useRecipeCatalogStore } from '@service/stores/recipeCatalog'
import { usePlatform } from '@service/contexts/platform'
import { upgradeUrl } from '@service/recipes/upgrade'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  DialogTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { cn } from '@service/components/lib/utils'
import { MarkdownRenderer } from '@service/components/help/markdown-renderer'
import {
  clusterMeta,
  recipeFitReasons,
  deriveAfterApplySteps,
  deriveConsiderations,
  integrationLabel,
  audienceLabel,
  tierBadgeClass,
  recipePlanTier,
  tierPlanName,
  recipePlanBadge,
  addonPlanBadge,
  planLabel,
  missingCapabilities,
  DIFFICULTY_LABELS,
} from './catalog-taxonomy'
import { RecipeConstructs } from './RecipeConstructs'
import { CapabilityHint } from './CapabilityHint'
import { UseRecipeModal } from './UseRecipeModal'

const proseClass = 'max-w-[68ch] text-sm leading-relaxed text-foreground/80'

/**
 * A scannable section anchor: an icon tile beside a bold title (and optional
 * one-line description). Used for the structural sections so the eye can hop
 * down the page from anchor to anchor instead of wading through a flat wall.
 */
function SectionHeader({
  icon: Icon,
  title,
  description,
}: {
  icon: LucideIcon
  title: string
  description?: string
}) {
  const { translate } = useTranslation()
  return (
    <div className="flex items-start gap-3">
      <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
        <Icon className="h-4 w-4" aria-hidden="true" />
      </span>
      <div className="min-w-0 pt-1">
        <h2 className="text-base font-semibold leading-none text-foreground">{translate(title)}</h2>
        {description && (
          <p className="mt-1.5 text-sm text-muted-foreground">{translate(description)}</p>
        )}
      </div>
    </div>
  )
}

/** Indents a section's body to hang under the {@link SectionHeader} title. */
function SectionBody({ children }: { children: ReactNode }) {
  return <div className="sm:pl-11">{children}</div>
}

/**
 * One authored prose section. These are the narrative read, so they use a clean
 * editorial heading (no icon) to set them apart from the icon-anchored
 * structural sections around them.
 */
function ProseSection({ heading, body }: { heading: string; body: string }) {
  const { translate } = useTranslation()
  return (
    <section className="space-y-2.5">
      <h3 className="text-[0.95rem] font-semibold text-foreground">{translate(heading)}</h3>
      <MarkdownRenderer content={body} className={proseClass} />
    </section>
  )
}

/**
 * The recipe's long-form explainer: what it does, who it's for, how it works,
 * and any recipe-specific extra sections, in the same order the website renders.
 */
function RecipeProse({ recipe }: { recipe: CatalogRecipe }) {
  const extras = recipe.extraSections ?? []
  const afterIntro = extras.filter((s) => s.position === 'afterIntro')
  const atEnd = extras.filter((s) => s.position !== 'afterIntro')
  const whoMarkdown = (recipe.useCases ?? []).map((u) => `- ${u}`).join('\n')

  const hasProse =
    recipe.whatItDoes || recipe.mechanics || whoMarkdown || extras.length > 0
  if (!hasProse) return null

  return (
    <section className="space-y-5">
      <SectionHeader icon={Workflow} title="How this recipe works" />
      <SectionBody>
        <div className="space-y-8">
          {recipe.whatItDoes && <ProseSection heading="What this recipe does" body={recipe.whatItDoes} />}
          {afterIntro.map((s) => <ProseSection key={s.heading} heading={s.heading} body={s.body} />)}
          {whoMarkdown && <ProseSection heading="Who it's for" body={whoMarkdown} />}
          {recipe.mechanics && <ProseSection heading="How it pays" body={recipe.mechanics} />}
          {atEnd.map((s) => <ProseSection key={s.heading} heading={s.heading} body={s.body} />)}
        </div>
      </SectionBody>
    </section>
  )
}

/**
 * The at-a-glance summary as a clean key-value spec list (label left, value
 * right, divided rows) rather than a grid of ragged boxes — the standard
 * "details/properties" pattern, which reads calmly and tolerates variable-length
 * values.
 */
function SnapshotGrid({ snapshot }: { snapshot: RecipeSnapshot }) {
  const { translate } = useTranslation()
  const rows: [string, string | undefined][] = [
    ['Best for', snapshot.bestFor],
    ['Goal', snapshot.mainGoal],
    ['Collaborators', snapshot.partners],
    ['Tracks', snapshot.actionsTracked],
    ['Rewards', snapshot.rewardsSupported],
    ['Starting point', snapshot.startingPoint],
  ]
  return (
    <section className="space-y-5">
      <SectionHeader icon={Gauge} title="At a glance" />
      <SectionBody>
        <dl className="divide-y rounded-xl border">
          {rows
            .filter(([, value]) => value)
            .map(([label, value]) => (
              <div key={label} className="flex flex-col gap-1 px-5 py-4 sm:flex-row sm:gap-8">
                <dt className="shrink-0 text-sm text-muted-foreground sm:w-40">{translate(label)}</dt>
                <dd className="text-sm leading-relaxed text-foreground">{value}</dd>
              </div>
            ))}
        </dl>
      </SectionBody>
    </section>
  )
}

/**
 * Fit status as a compact card for the right rail: answers "can I apply this
 * right now" beside the apply panel, instead of a full-width stacked band.
 *
 * A plan-tier gap takes priority over a capability gap: activating a missing
 * integration wouldn't fix a recipe the current plan doesn't cover, so that's
 * the more fundamental blocker to surface first.
 */
function FitCard({
  recipe,
  tierLabel,
}: {
  recipe: CatalogRecipe
  /** Set when the recipe's base tier is above the install's plan. */
  tierLabel?: string
}) {
  const { translate } = useTranslation()
  const storeCapabilities = useRecipeCatalogStore((s) => s.store.capabilities)
  const missing = missingCapabilities(recipe, storeCapabilities)
  if (tierLabel) {
    return (
      <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4">
        <div className="flex items-center gap-2.5">
          <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-600 dark:text-amber-400">
            <AlertTriangle className="h-4 w-4" aria-hidden="true" />
          </span>
          <p className="text-sm font-medium text-amber-700 dark:text-amber-400">
            {translate('Needs a higher plan')}
          </p>
        </div>
        <p className="mt-2.5 text-xs leading-relaxed text-muted-foreground">
          {translate('This recipe needs the {plan} plan. Upgrade to apply it.').replace('{plan}', tierLabel)}
        </p>
      </div>
    )
  }
  if (recipe.fits) {
    return (
      <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4">
        <div className="flex items-center gap-2.5">
          <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
            <Check className="h-4 w-4" aria-hidden="true" />
          </span>
          <p className="text-sm font-medium text-emerald-700 dark:text-emerald-400">
            {translate('Works with your current setup')}
          </p>
        </div>
        <p className="mt-2.5 text-xs leading-relaxed text-muted-foreground">
          {translate('You can apply it right away.')}
        </p>
      </div>
    )
  }
  return (
    <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4">
      <div className="flex items-center gap-2.5">
        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 text-amber-600 dark:text-amber-400">
          <AlertTriangle className="h-4 w-4" aria-hidden="true" />
        </span>
        <p className="text-sm font-medium text-amber-700 dark:text-amber-400">
          {translate('Needs setup first')}
        </p>
      </div>
      <p className="mt-2.5 text-xs leading-relaxed text-muted-foreground">
        {translate("This recipe needs setup that isn't active on your store yet.")}
      </p>
      {missing.length > 0 && (
        <ul className="mt-2.5 list-disc space-y-1 pl-4 text-xs text-muted-foreground">
          {missing.map((capability) => (
            <li key={capability}>
              <CapabilityHint capability={capability} />
            </li>
          ))}
        </ul>
      )}
      {recipe.unmetRequirements && recipe.unmetRequirements.length > 0 && (
        <ul className="mt-2.5 list-disc space-y-1 pl-4 text-xs text-muted-foreground">
          {recipe.unmetRequirements.map((req) => (
            <li key={req}>{req}</li>
          ))}
        </ul>
      )}
    </div>
  )
}

/**
 * Optional capabilities that unlock above the recipe's base tier. In Siren
 * Cloud an add-on that every plan includes carries no plan pill.
 */
function OptionalUpgrades({ enhancements }: { enhancements: RecipeEnhancement[] }) {
  const { isWordPress } = usePlatform()
  return (
    <section className="space-y-5">
      <SectionHeader
        icon={TrendingUp}
        title="Optional upgrades"
        description={
          isWordPress
            ? 'Not needed to run this recipe. Each unlocks on a higher plan.'
            : 'Not needed to run this recipe. An add-on marked with a plan needs that plan.'
        }
      />
      <SectionBody>
        <div className="grid gap-4 sm:grid-cols-2">
          {enhancements.map((enhancement) => {
            const badge = addonPlanBadge(enhancement, { isWordPress })
            return (
            <div key={enhancement.key} className="rounded-lg border p-4">
              <div className="flex items-start justify-between gap-2">
                <span className="text-sm font-medium">{enhancement.label}</span>
                {badge && (
                  <span
                    className={cn(
                      'inline-flex shrink-0 items-center rounded-full border px-2.5 py-0.5 text-[0.7rem] font-medium',
                      tierBadgeClass(enhancement.tier),
                    )}
                  >
                    {badge}
                  </span>
                )}
              </div>
              <p className="mt-1 text-sm text-muted-foreground">{enhancement.adds}</p>
            </div>
            )
          })}
        </div>
      </SectionBody>
    </section>
  )
}

/** "Similar recipes, and when to use each" — disambiguation against siblings. */
function SimilarRecipes({
  items,
  onOpen,
}: {
  items: SimilarProgram[]
  onOpen: (slug: string) => void
}) {
  const { translate } = useTranslation()
  return (
    <section className="space-y-5">
      <SectionHeader icon={GitCompare} title="Similar recipes, and when to use each" />
      <SectionBody>
        <div className="space-y-3">
          {items.map((item) => (
            <div key={item.slug} className="rounded-lg border p-4">
              <button
                type="button"
                onClick={() => onOpen(item.slug)}
                className="text-sm font-medium text-primary hover:underline"
              >
                {item.title}
              </button>
              <p className="mt-1 text-sm text-muted-foreground">{item.difference}</p>
              <p className="mt-1 text-sm">
                <span className="font-medium">{translate('Choose it when:')}</span>{' '}
                <span className="text-muted-foreground">{item.chooseWhen}</span>
              </p>
            </div>
          ))}
        </div>
      </SectionBody>
    </section>
  )
}

/**
 * Hook that resolves a recipe by slug from the loaded catalog, loading the
 * catalog first if needed.
 */
function useRecipeBySlug(slug: string | null | undefined) {
  const { status, recipes, load, error } = useRecipeCatalogStore()
  const { isWordPress, capabilities } = usePlatform()
  const canBrowseRecipes = capabilities.recipeExport === true
  const retry = () => void load({ isWordPress })

  useEffect(() => {
    if (canBrowseRecipes && slug && status === 'idle') {
      void load({ isWordPress })
    }
  }, [canBrowseRecipes, slug, status, load, isWordPress])

  const recipe = useMemo(
    () => (slug ? recipes.find((r) => r.slug === slug) ?? null : null),
    [slug, recipes],
  )

  return { recipe, status, error, retry, canBrowseRecipes }
}

/**
 * The shared detail body: title, buyer question, description, "What this
 * creates", and the "Apply this recipe" panel. Used by both the dialog and the
 * standalone route.
 */
function RecipeDetailBody({ recipe }: { recipe: CatalogRecipe }) {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const [modalOpen, setModalOpen] = useState(false)

  const cluster = clusterMeta(recipe.type)
  const ClusterIcon = cluster.icon
  const fit = recipeFitReasons(recipe)
  const steps = deriveAfterApplySteps(recipe)
  const { isWordPress } = usePlatform()
  const considerations = deriveConsiderations(recipe, { isWordPress })
  // The rail always names a plan. The header pill follows the card's rule, so
  // Siren Cloud skips it for a recipe every Cloud plan covers.
  const tierLabel = tierPlanName(recipePlanTier(recipe), { isWordPress })
  const headerBadge = recipePlanBadge(recipe, { isWordPress })
  const difficultyLabel = DIFFICULTY_LABELS[recipe.difficulty] ?? recipe.difficulty
  const openRecipe = (slug: string) => navigate(`/recipes/browse/${slug}`)

  // The server decides this, from what the recipe actually uses against what
  // this site's plan covers. Surfacing it here means a merchant learns it with
  // an upgrade link before the wizard, instead of after stepping through it and
  // hitting a rejected apply.
  const requiredPlan = recipe.requiredPlan
  const recipeExceedsTier = requiredPlan !== undefined
  const requiredPlanLabel = requiredPlan ? planLabel(requiredPlan) : null

  const plural = (n: number, noun: string) => `${n} ${noun}${n === 1 ? '' : 's'}`
  const createsSummary = [
    recipe.creates.programs.length && plural(recipe.creates.programs.length, 'program'),
    recipe.creates.groups.length && plural(recipe.creates.groups.length, 'group'),
    recipe.creates.distributors.length && plural(recipe.creates.distributors.length, 'distributor'),
  ]
    .filter(Boolean)
    .join(', ')

  return (
    <div className="space-y-12">
      {/* ── FULL-WIDTH HEADER ── identity, fit, and the at-a-glance facts span
          the page so they breathe, before the body drops into two columns. */}
      <header className="space-y-6">
        <div className="space-y-5">
          <div className="flex flex-wrap items-center gap-2">
            <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
              <ClusterIcon className="h-3.5 w-3.5" aria-hidden="true" />
              {translate(cluster.label)}
            </span>
            {headerBadge && (
              <span
                className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground"
                data-testid="recipe-plan-badge"
              >
                {translate(headerBadge.label)}
              </span>
            )}
            <span className="rounded-full border px-2.5 py-1 text-xs text-muted-foreground">
              {translate(difficultyLabel)}
            </span>
            {recipe.popular && (
              <span className="inline-flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                <Sparkles className="h-3.5 w-3.5" aria-hidden="true" />
                {translate('Popular')}
              </span>
            )}
            {recipe.recurring && (
              <span className="inline-flex items-center gap-1 rounded-full bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                <RefreshCw className="h-3.5 w-3.5" aria-hidden="true" />
                {translate('Recurring / retention')}
              </span>
            )}
          </div>
          <h1 className="text-3xl font-semibold leading-tight tracking-tight">{recipe.title}</h1>
          {recipe.buyerQuestion && (
            <p className="max-w-[640px] border-l-2 border-primary/50 pl-4 text-lg italic leading-snug text-foreground/90">
              “{recipe.buyerQuestion}”
            </p>
          )}
          <p className="max-w-[640px] text-base leading-relaxed text-muted-foreground">
            {recipe.description}
          </p>
          {/* Works with */}
          {(recipe.integrations.length > 0 || (recipe.audiences?.length ?? 0) > 0) && (
            <div className="flex flex-wrap items-center gap-2 pt-1">
              <span className="text-[0.7rem] font-semibold uppercase tracking-wide text-muted-foreground">
                {translate('Works with')}
              </span>
              {recipe.integrations.map((slug) => (
                <span key={slug} className="rounded-md border px-2.5 py-1 text-xs">
                  {integrationLabel(slug)}
                </span>
              ))}
              {(recipe.audiences ?? []).map((slug) => (
                <span key={slug} className="rounded-md bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                  {audienceLabel(slug)}
                </span>
              ))}
            </div>
          )}
        </div>
      </header>

      {/* ── 2-COLUMN BODY ── understanding content beside the sticky apply rail. */}
      <div className="grid items-start gap-x-16 gap-y-14 lg:grid-cols-[minmax(0,1fr)_344px]">
        <div className="min-w-0 space-y-14">
          {/* At a glance */}
          {recipe.program?.snapshot && <SnapshotGrid snapshot={recipe.program.snapshot} />}

          {/* Right fit: choose / skip */}
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="rounded-lg border border-primary/25 bg-primary/5 p-5">
              <div className="flex items-center gap-2 text-sm font-medium text-primary">
                <Check className="h-4 w-4" aria-hidden="true" />
                {translate('Choose this if')}
              </div>
              <p className="mt-2.5 text-sm leading-relaxed text-muted-foreground">{translate(fit.chooseIf)}</p>
            </div>
            <div className="rounded-lg border p-5">
              <div className="flex items-center gap-2 text-sm font-medium">
                <Minus className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                {translate('Skip this if')}
              </div>
              <p className="mt-2.5 text-sm leading-relaxed text-muted-foreground">{translate(fit.skipIf)}</p>
            </div>
          </div>

          {/* What this creates */}
          <section className="space-y-5">
            <SectionHeader
              icon={Layers}
              title="What this creates"
              description="Open each one to see its role in the recipe, how it pays, and the events it tracks."
            />
            <SectionBody>
              <RecipeConstructs recipe={recipe} />
            </SectionBody>
          </section>

          {/* Long-form explainer (the same prose the website shows) */}
          <RecipeProse recipe={recipe} />

          {/* Optional upgrades */}
          {recipe.enhancements && recipe.enhancements.length > 0 && (
            <OptionalUpgrades enhancements={recipe.enhancements} />
          )}

          {/* Similar recipes */}
          {recipe.program?.similarPrograms && recipe.program.similarPrograms.length > 0 && (
            <SimilarRecipes items={recipe.program.similarPrograms} onOpen={openRecipe} />
          )}

          {/* After applying */}
          <section className="space-y-5">
            <SectionHeader icon={ListChecks} title="What you'll do after applying" />
            <SectionBody>
              <ol className="space-y-2.5">
                {steps.map((step, i) => (
                  <li key={step} className="flex gap-3 text-sm">
                    <span className="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-medium text-primary">
                      {i + 1}
                    </span>
                    <span className="text-foreground/80">{translate(step)}</span>
                  </li>
                ))}
              </ol>
            </SectionBody>
          </section>

          {/* Reference zone — demoted below a divider so it doesn't compete with
              the decision-and-understanding content above. */}
          <div className="space-y-10 border-t pt-10">
            {/* Good to know */}
            <section className="space-y-5">
              <SectionHeader icon={Info} title="Worth knowing before you apply" />
              <SectionBody>
                <ul className="space-y-1.5">
                  {considerations.map((note) => (
                    <li key={note} className="flex gap-2 text-sm text-muted-foreground">
                      <span className="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-muted-foreground" aria-hidden="true" />
                      <span>{translate(note)}</span>
                    </li>
                  ))}
                </ul>
              </SectionBody>
            </section>

            {/* FAQs */}
            {recipe.faqs && recipe.faqs.length > 0 && (
              <section className="space-y-5">
                <SectionHeader icon={HelpCircle} title="Frequently asked questions" />
                <SectionBody>
                  <dl className="space-y-2.5">
                    {recipe.faqs.map((faq) => (
                      <div key={faq.question} className="rounded-lg border p-4">
                        <dt className="text-sm font-medium">{faq.question}</dt>
                        <dd className="mt-1.5 text-sm leading-relaxed text-muted-foreground">{faq.answer}</dd>
                      </div>
                    ))}
                  </dl>
                </SectionBody>
              </section>
            )}

            {/* Tags */}
            {recipe.tags && recipe.tags.length > 0 && (
              <div className="flex flex-wrap gap-1.5">
                {recipe.tags.map((tag) => (
                  <span key={tag} className="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                    {tag}
                  </span>
                ))}
              </div>
            )}
          </div>
        </div>

        {/* Sticky summary + primary action */}
        <div className="space-y-4 lg:sticky lg:top-6 lg:self-start">
          <FitCard recipe={recipe} tierLabel={requiredPlanLabel ?? undefined} />
          <div className="rounded-xl border bg-card p-5">
            {recipeExceedsTier ? (
              <Button asChild className="w-full">
                <a href={upgradeUrl(isWordPress, requiredPlan ?? recipe.tier, 'recipe-base')} target="_blank" rel="noreferrer">
                  {translate('Upgrade to {plan}').replace('{plan}', requiredPlanLabel ?? '')}
                </a>
              </Button>
            ) : (
              <Button className="w-full" disabled={!recipe.fits} onClick={() => setModalOpen(true)}>
                {translate('Use this recipe')}
              </Button>
            )}
            {!recipeExceedsTier && !recipe.fits && (
              <p className="mt-2 text-center text-xs text-muted-foreground">
                {translate('Activate the setup noted above to apply this recipe.')}
              </p>
            )}
            <dl className="mt-5 space-y-3 border-t pt-4 text-sm">
              <div className="flex items-center justify-between gap-3">
                <dt className="text-muted-foreground">{translate('Plan')}</dt>
                <dd className="font-medium" data-testid="recipe-plan-value">{translate(tierLabel)}</dd>
              </div>
              <div className="flex items-center justify-between gap-3">
                <dt className="text-muted-foreground">{translate('Difficulty')}</dt>
                <dd className="font-medium">{translate(difficultyLabel)}</dd>
              </div>
              {createsSummary && (
                <div className="flex items-start justify-between gap-3">
                  <dt className="shrink-0 text-muted-foreground">{translate('Creates')}</dt>
                  <dd className="text-right font-medium">{createsSummary}</dd>
                </div>
              )}
            </dl>
          </div>
        </div>
      </div>

      <UseRecipeModal recipe={recipe} open={modalOpen} onOpenChange={setModalOpen} />
    </div>
  )
}


/**
 * Detail rendered inside a dialog, opened from the browser. `slug` null = closed.
 */
export function RecipeDetailDialog({
  slug,
  onClose,
}: {
  slug: string | null
  onClose: () => void
}) {
  const { recipe } = useRecipeBySlug(slug)

  return (
    <Dialog open={slug !== null} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] max-w-4xl overflow-y-auto">
        {/* The body renders the title visually; this satisfies Radix's a11y
            requirement without duplicating it on screen. */}
        <DialogTitle className="sr-only">{recipe?.title ?? 'Recipe'}</DialogTitle>
        {recipe && <RecipeDetailBody key={recipe.slug} recipe={recipe} />}
      </DialogContent>
    </Dialog>
  )
}

/**
 * Standalone detail route (`/recipes/browse/:slug`). Resolves the recipe by
 * slug, loading the catalog if a user deep-links straight here.
 */
export function RecipeDetailScreen() {
  const { translate } = useTranslation()
  const { slug } = useParams<{ slug: string }>()
  const { recipe, status, error, retry, canBrowseRecipes } = useRecipeBySlug(slug)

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
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Loading recipe…')} />
      </div>
    )
  }

  if (status === 'error') {
    return (
      <div className="space-y-4">
        <div className="p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
          {error ?? translate('Could not load recipes')}
        </div>
        <Button onClick={retry}>{translate('Try again')}</Button>
      </div>
    )
  }

  if (!recipe) {
    return (
      <Card className="mx-auto max-w-md">
        <CardHeader>
          <CardTitle>{translate('Recipe not found')}</CardTitle>
        </CardHeader>
        <CardContent>
          <Button asChild variant="outline">
            <Link to="/recipes/browse">{translate('Back to recipes')}</Link>
          </Button>
        </CardContent>
      </Card>
    )
  }

  return (
    <div className="space-y-6">
      <Link
        to="/recipes/browse"
        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
      >
        <ArrowLeft className="h-4 w-4" aria-hidden="true" />
        {translate('Back to recipes')}
      </Link>
      <RecipeDetailBody key={recipe.slug} recipe={recipe} />
    </div>
  )
}
