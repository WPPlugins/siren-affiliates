import type { ReactNode } from 'react'
import { PlanUpgradeNotice } from '@service/components/plan-upgrade-notice'
import { fill, useTranslation } from '@service/i18n'

/** "essentials" becomes "Essentials". Plan names are proper nouns and are not translated. */
function planName(plan: string): string {
  return plan.charAt(0).toUpperCase() + plan.slice(1)
}

/**
 * A recipe the server refused for its plan. Where the edition shows upgrade
 * prompts it draws the plan upgrade notice, with its link to pricing. The
 * free plugin compiles that notice to an unshipped stand-in, which can't
 * render, so there FEATURE_RECIPE_UPGRADE_PROMPT is off and the person reads
 * the plan in words: "This recipe needs the Essentials plan, which includes
 * distributors."
 */
export function RecipePlanRefusal({ feature, plan }: { feature: string; plan: string }): ReactNode {
  const { translate } = useTranslation()
  if (import.meta.env.FEATURE_RECIPE_UPGRADE_PROMPT) return <PlanUpgradeNotice feature={feature} plan={plan} />

  return (
    <p data-testid="recipe-plan-refusal" className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
      {fill(translate('This recipe needs the {plan} plan, which includes {feature}.'), { plan: planName(plan), feature })}
    </p>
  )
}
