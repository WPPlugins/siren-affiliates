import { useState } from 'react'
import { ChevronDown, Layers, Users, Share2, Zap } from 'lucide-react'
import type { CatalogRecipe } from '@service/api/catalog'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import { getCommissionText, ProgramFlowDiagram } from '@service/components/help/ProgramFlowDiagram'
import { ProgramGroupFlowDiagram } from '@service/components/help/ProgramGroupFlowDiagram'
import { parseRecipeConstructs, type RecipeConstruct } from './catalog-taxonomy'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { findCurrencyDefinition } from '@core/utils/currency'

const KIND_ICON = {
  Program: Layers,
  'Program group': Users,
  Distributor: Share2,
  Event: Zap,
} as const

/**
 * Writes a program's payout amounts. A currency the recipe brings with it is
 * not in the org's registry until the recipe is applied. Recipes create those
 * as whole-unit currencies, so the stored number is the number to show, beside
 * the recipe's own symbol.
 */
function useConstructAmount(construct: RecipeConstruct): (stored: number) => string {
  const { formatMoney, definitions } = useMoneyFormatter()
  const units = construct.kind === 'Program' ? construct.program.units : undefined
  const unitsLabel = construct.kind === 'Program' ? construct.program.unitsLabel : undefined
  const leads = construct.kind === 'Program' && construct.program.unitsLabelLeads
  const recipeOwned = Boolean(units && unitsLabel && !findCurrencyDefinition(units, definitions))

  return (stored) => {
    if (!recipeOwned) return formatMoney(stored, units)

    const amount = stored.toLocaleString('en-US')
    return leads ? `${unitsLabel}${amount}` : `${amount} ${unitsLabel}`
  }
}

/**
 * The expanded body of a construct drawer: the same Siren flow diagram the
 * program / group view screens render for programs and groups, or a spec
 * summary for distributors (whose recipe payload is too sparse to drive their
 * flow diagram without showing an "incomplete" state).
 */
function ConstructDetail({ construct }: { construct: RecipeConstruct }) {
  const { translate } = useTranslation()
  const formatAmount = useConstructAmount(construct)

  if (construct.kind === 'Program') {
    return (
      <ProgramFlowDiagram
        formatAmount={formatAmount}
        engagementTypes={construct.program.engagementTypes}
        engagementTypeNames={construct.program.engagementTypeNames}
        resolverType={construct.program.resolverType}
        incentiveType={construct.program.incentiveType}
        transactionCompilers={construct.program.transactionCompilers}
        commissionConfig={construct.program.commissionConfig}
        conversionTypes={construct.program.conversionTypes}
      />
    )
  }

  if (construct.kind === 'Program group') {
    return (
      <ProgramGroupFlowDiagram
        sorterType={construct.group.sorterType as 'newestBindingWins' | 'oldestBindingWins'}
        programCount={construct.group.programCount}
        programNames={construct.group.programNames}
      />
    )
  }

  return (
    <div className="grid gap-2 sm:grid-cols-3">
      {construct.specs.map((spec) => (
        <div key={spec.label} className="rounded-md border bg-background p-2.5">
          <p className="text-[0.65rem] font-semibold uppercase tracking-wide text-muted-foreground">
            {translate(spec.label)}
          </p>
          <p className="mt-0.5 text-sm font-medium leading-snug">{spec.value}</p>
        </div>
      ))}
    </div>
  )
}

/**
 * One expandable construct drawer: a header that always shows the name, kind,
 * and a one-line summary, expanding to reveal the role note, functional
 * description, and the construct's flow diagram or spec summary.
 */
function ConstructDrawer({ construct, badge, savedSettings = false }: { construct: RecipeConstruct; badge?: string; savedSettings?: boolean }) {
  const { translate } = useTranslation()
  const [open, setOpen] = useState(false)
  const formatAmount = useConstructAmount(construct)
  const Icon = KIND_ICON[construct.kind]
  // Saved settings may differ from the recipe's own words, so the summary
  // reads the saved reward, which stays in view while the drawer is closed.
  const savedReward =
    construct.kind === 'Program' && construct.program.incentiveType
      ? getCommissionText(construct.program.incentiveType, construct.program.commissionConfig, formatAmount, construct.program.conversionTypes)
      : ''
  const summary = savedSettings ? savedReward : construct.roleNote || construct.description || ''

  return (
    <div className="overflow-hidden rounded-lg border">
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        className="flex w-full items-center gap-3 p-4 text-left transition-colors hover:bg-muted/30"
      >
        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
          <Icon className="h-4 w-4" aria-hidden="true" />
        </span>
        <span className="min-w-0 flex-1">
          <span className="flex flex-wrap items-center gap-2">
            <span className="font-medium">{construct.name}</span>
            <span className="rounded-full bg-muted px-2 py-0.5 text-[0.65rem] font-medium uppercase tracking-wide text-muted-foreground">
              {translate(construct.kind)}
            </span>
            {badge && (
              <span className="rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-[0.65rem] font-medium text-primary">
                {translate(badge)}
              </span>
            )}
          </span>
          {summary && !open && (
            <span className="mt-0.5 line-clamp-1 text-sm text-muted-foreground">{translate(summary)}</span>
          )}
        </span>
        <ChevronDown
          className={cn('h-4 w-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')}
          aria-hidden="true"
        />
      </button>

      {open && (
        <div className="space-y-4 border-t bg-muted/20 p-4">
          {construct.roleNote && (
            <div className="rounded-md border border-primary/25 bg-primary/5 p-3">
              <p className="text-xs font-semibold uppercase tracking-wide text-primary">
                {translate('Its role in this recipe')}
              </p>
              <p className="mt-1 text-sm text-muted-foreground">{translate(construct.roleNote)}</p>
            </div>
          )}

          {!savedSettings && construct.description && (
            <p className="text-sm leading-relaxed text-muted-foreground">{translate(construct.description)}</p>
          )}

          <ConstructDetail construct={construct} />
        </div>
      )}
    </div>
  )
}

/**
 * The "What this creates" section of the recipe detail page: an expandable
 * drawer per program, group, and distributor the recipe creates. When `values`
 * (the apply-panel edits) are passed, the previews update live to match.
 * `badges` adds a short label beside a construct's kind, keyed by its name,
 * such as the plan it needs.
 */
export function RecipeConstructs({
  recipe,
  values,
  badges,
  savedSettings = false,
}: {
  recipe: CatalogRecipe
  values?: Record<string, string | number>
  badges?: Record<string, string>
  savedSettings?: boolean
}) {
  const constructs = parseRecipeConstructs(recipe, values)
  if (constructs.length === 0) return null

  return (
    <div className="space-y-2.5">
      {constructs.map((construct) => (
        <ConstructDrawer
          key={`${construct.kind}-${construct.name}`}
          construct={construct}
          badge={badges?.[construct.name]}
          savedSettings={savedSettings}
        />
      ))}
    </div>
  )
}
