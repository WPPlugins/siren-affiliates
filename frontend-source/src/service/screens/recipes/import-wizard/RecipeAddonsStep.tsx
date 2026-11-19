import type { ReactNode } from 'react'
import { ArrowRight } from 'lucide-react'
import type { ValidationError } from '@service/api/recipes'
import { EditorSectionCard } from '@service/components/editor/EditorSectionCard'
import { cardPrompt } from '@service/components/editor/stepsNeedingAnswer'
import { Checkbox } from '@service/components/ui'
import { usePlatform } from '@service/contexts/platform'
import { fill, useTranslation } from '@service/i18n'
import { upgradeUrl } from '@service/recipes/upgrade'
import type { FormRequirement } from '@service/utils/form-requirements'
import { addonPlanBadge } from '../catalog-taxonomy'
import { featureName } from '../featureName'
import { RecipePlanRefusal } from '../RecipePlanRefusal'
import { FieldInput, fieldNeedShown } from './RecipeCustomizeStep'
import type { CatalogCustomization } from './useCatalogCustomization'

/**
 * The wizard's Choose add-ons step (packet B1): one EditorSectionCard,
 * variant `step`, `id` `addon-<key>`, per add-on, with a checkbox named by the
 * add-on's label, its "adds" line, its plan badge, and its fields once turned
 * on. An add-on turned on above the site's plan says so with an upgrade link,
 * and the card wears "Turn this off or upgrade" once a press finds it. A plan
 * refusal from the server's check shows above the cards. An add-on held
 * back because the recipe takes its program from a choice is named in one
 * line above the cards, saying why (WithheldAddons). With no add-on on
 * offer the wizard has no add-ons step, and the line moves to Customize.
 */
/** "A", "A and B", "A, B and C". */
function listAnd(names: string[], translate: (text: string) => string): string {
  if (names.length <= 1) return names.join('')
  return fill(translate('{first} and {last}'), { first: names.slice(0, -1).join(', '), last: names[names.length - 1] })
}

export function RecipeAddonsStep({ catalog, missing }: { catalog: CatalogCustomization; missing: FormRequirement[] }): ReactNode {
  const { translate } = useTranslation()
  const { isWordPress } = usePlatform()

  return (
    <div className="space-y-3">
      {catalog.planErrors.map((error: ValidationError & { plan?: string | null }) =>
        error.plan ? <RecipePlanRefusal key={`${error.plan}-${error.capability}`} feature={featureName(error.capability, translate)} plan={error.plan} /> : null,
      )}
      <WithheldAddons catalog={catalog} />
      {catalog.addons.map((addon) => {
        const on = catalog.selected.includes(addon.key)
        const addsId = `addon-adds-${addon.key}`
        return (
          <EditorSectionCard
            key={addon.key}
            id={`addon-${addon.key}`}
            title={addon.label}
            planTag={addonPlanBadge(addon, { isWordPress }) ?? undefined}
            summary=""
            open
            onOpenChange={() => {}}
            variant="step"
            needs={cardPrompt(missing, `addon-${addon.key}`)}
          >
            <div className="space-y-4">
              <div className="flex items-start gap-3">
                <Checkbox
                  id={`addon-check-${addon.key}`}
                  checked={on}
                  onCheckedChange={() => catalog.toggle(addon.key)}
                  aria-labelledby={`h-addon-${addon.key}`}
                  aria-describedby={addsId}
                  className="mt-0.5"
                />
                <label id={addsId} htmlFor={`addon-check-${addon.key}`} className="cursor-pointer text-sm text-muted-foreground">
                  {addon.adds}
                </label>
              </div>
              {catalog.overPlan(addon) ? (
                <div className="space-y-2 rounded-md border border-amber-500/30 bg-amber-500/10 p-3 text-sm">
                  <p>
                    {fill(translate('{addon} is included on the {plan} plan. Upgrade your plan to import it, or turn it off to import the rest.'), {
                      addon: addon.label,
                      plan: addon.tierLabel,
                    })}
                  </p>
                  <a
                    href={upgradeUrl(isWordPress, addon.tier, 'recipe-addon')}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-1 font-medium text-primary underline-offset-2 hover:underline"
                  >
                    {fill(translate('Upgrade to {plan}'), { plan: addon.tierLabel })}
                    <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                  </a>
                </div>
              ) : null}
              {on && (addon.fields?.length ?? 0) > 0 ? (
                <div className="space-y-4 border-t pt-4">
                  {(addon.fields ?? []).map((field) => (
                    <FieldInput
                      key={field.path}
                      field={field}
                      value={catalog.addonValues[field.path]}
                      error={catalog.fieldErrors[field.path] ?? fieldNeedShown(missing, `addon-${addon.key}`, field.path)}
                      onChange={(value) => catalog.setAddonValue(field.path, value)}
                    />
                  ))}
                </div>
              ) : null}
            </div>
          </EditorSectionCard>
        )
      })}
    </div>
  )
}

/**
 * The muted line naming the add-ons held back because the recipe takes its
 * program from a choice, with why: "Collaborator group isn't offered here,
 * because it would change the program you choose." Nothing when none is.
 */
export function WithheldAddons({ catalog }: { catalog: Pick<CatalogCustomization, 'withheld'> }): ReactNode {
  const { translate } = useTranslation()
  if (catalog.withheld.length === 0) return null

  return (
    <p data-testid="addons-withheld" className="text-sm text-muted-foreground">
      {fill(
        catalog.withheld.length === 1
          ? translate("{addons} isn't offered here, because it would change the program you choose.")
          : translate("{addons} aren't offered here, because they would change the program you choose."),
        { addons: listAnd(catalog.withheld.map((addon) => addon.label), translate) },
      )}
    </p>
  )
}
