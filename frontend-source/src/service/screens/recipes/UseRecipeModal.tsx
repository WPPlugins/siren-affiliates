import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Check, ArrowLeft, ArrowRight, Sparkles } from 'lucide-react'
import { applyRecipe } from '@service/api/recipes'
import type { CatalogRecipe, CatalogCustomizableField, RecipeEnhancement } from '@service/api/catalog'
import {
  Button,
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  Input,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import { usePlatform } from '@service/contexts/platform'
import type { TierId } from '@service/api/catalog'
import {
  buildApplyPayloadWithAddons,
  tierBadgeClass,
  tierOrder,
  type SelectedAddon,
} from './catalog-taxonomy'
import { isEnhancementApplicable, type EnhancementKey } from '@service/recipes/enhancements'
import { upgradeUrl } from '@service/recipes/upgrade'

type FieldValues = Record<string, string | number>
type StepId = 'customize' | 'addons' | 'review'

const STEP_LABEL: Record<StepId, string> = {
  customize: 'Customize',
  addons: 'Add-ons',
  review: 'Review',
}

function defaultsFor(fields: { path: string; default: string | number }[]): FieldValues {
  const values: FieldValues = {}
  for (const field of fields) values[field.path] = field.default
  return values
}

function parsePayload(recipe: CatalogRecipe): Record<string, unknown> {
  try {
    return typeof recipe.payload === 'string'
      ? (JSON.parse(recipe.payload) as Record<string, unknown>)
      : (recipe.payload as unknown as Record<string, unknown>)
  } catch {
    return {}
  }
}

/**
 * The "Use this recipe" workflow: a stepped modal that customizes the base
 * recipe, optionally turns on add-ons (each grafting its config into the
 * payload), then applies the assembled payload directly. Mirrors the website's
 * modal, but the final step applies in-place instead of handing off to a URL.
 */
export function UseRecipeModal({
  recipe,
  open,
  onOpenChange,
}: {
  recipe: CatalogRecipe
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { translate } = useTranslation()
  const navigate = useNavigate()

  const payload = useMemo(() => parsePayload(recipe), [recipe])
  const baseFields = recipe.customizableFields ?? []
  // Only the add-ons that can be grafted into this recipe's payload are
  // toggleable; site-level ones (branded portal, cash payouts) are informational.
  const addons = useMemo<RecipeEnhancement[]>(
    () => (recipe.enhancements ?? []).filter((e) => isEnhancementApplicable(payload, e.key as EnhancementKey)),
    [recipe.enhancements, payload],
  )

  const steps = useMemo<StepId[]>(() => {
    const list: StepId[] = []
    if (baseFields.length > 0) list.push('customize')
    if (addons.length > 0) list.push('addons')
    list.push('review')
    return list
  }, [baseFields.length, addons.length])

  const [stepIdx, setStepIdx] = useState(0)
  const step = steps[Math.min(stepIdx, steps.length - 1)]

  const [baseValues, setBaseValues] = useState<FieldValues>(() => defaultsFor(baseFields))
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const [addonValues, setAddonValues] = useState<FieldValues>(() =>
    defaultsFor(addons.flatMap((a) => a.fields ?? [])),
  )
  const [applying, setApplying] = useState(false)
  const [errorMessage, setErrorMessage] = useState<string | null>(null)

  const createsOnlyDistributors =
    recipe.creates.distributors.length > 0 &&
    recipe.creates.programs.length === 0 &&
    recipe.creates.groups.length === 0
  const resultPath = createsOnlyDistributors ? '/distributors' : '/programs'

  const selectedEnhancements = addons.filter((a) => selected.has(a.key))
  const selectedAddons: SelectedAddon[] = selectedEnhancements.map((a) => ({
    key: a.key as EnhancementKey,
    fields: a.fields ?? [],
  }))

  // Upgrade gate. The install tier is known on WordPress (injected by the
  // plugin) but not yet on SaaS, so we can only proactively flag an add-on that
  // outranks the plan when we know the tier; otherwise we fall back to flagging
  // it reactively after apply is rejected.
  const { isWordPress, tier: installTier } = usePlatform()
  const [planRejected, setPlanRejected] = useState(false)
  const installTierOrder = installTier ? tierOrder(installTier as TierId) : null
  const exceedingAddons =
    installTierOrder === null
      ? []
      : selectedEnhancements.filter((a) => tierOrder(a.tier as TierId) > installTierOrder)
  const blockingAddons =
    exceedingAddons.length > 0 ? exceedingAddons : planRejected ? selectedEnhancements : []
  const upgradeAddon = blockingAddons.reduce<RecipeEnhancement | null>(
    (hi, a) => (!hi || tierOrder(a.tier as TierId) > tierOrder(hi.tier as TierId) ? a : hi),
    null,
  )
  const needsUpgrade = upgradeAddon !== null

  const toggleAddon = (key: string) => {
    setPlanRejected(false)
    setSelected((prev) => {
      const next = new Set(prev)
      if (next.has(key)) next.delete(key)
      else next.add(key)
      return next
    })
  }

  const isLast = stepIdx === steps.length - 1

  const handleApply = async () => {
    setApplying(true)
    setErrorMessage(null)
    try {
      const finalPayload = buildApplyPayloadWithAddons(recipe, baseValues, selectedAddons, addonValues)
      const snapshot = await applyRecipe(finalPayload)
      onOpenChange(false)
      if (snapshot.status === 'complete') {
        toast.success(translate('Recipe applied. Your new setup is ready.'))
        navigate(resultPath)
      } else {
        navigate(`/import/imports/${snapshot.jobId}`)
      }
    } catch (err) {
      const message =
        err instanceof Error ? err.message : translate('Could not apply this recipe. Please try again.')
      setErrorMessage(message)
      toast.error(message)
      // With add-ons selected, an apply failure is most likely the install's
      // plan not covering one of them — offer the upgrade path.
      if (selectedEnhancements.length > 0) setPlanRejected(true)
    } finally {
      setApplying(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="flex max-h-[88vh] max-w-2xl flex-col gap-0 overflow-hidden p-0">
        <DialogHeader className="border-b px-6 py-4">
          <DialogTitle className="text-base">
            {translate('Use this recipe')}: {recipe.title}
          </DialogTitle>
          <DialogDescription className="sr-only">
            {translate('Customize and apply this recipe.')}
          </DialogDescription>
          {steps.length > 1 && (
            <ol className="mt-3 flex items-center gap-2">
              {steps.map((s, i) => (
                <li key={s} className="flex items-center gap-2">
                  <span
                    className={cn(
                      'flex items-center gap-1.5 text-xs font-medium',
                      i === stepIdx ? 'text-foreground' : 'text-muted-foreground',
                    )}
                  >
                    <span
                      className={cn(
                        'flex h-5 w-5 items-center justify-center rounded-full text-[0.7rem]',
                        i < stepIdx
                          ? 'bg-primary text-primary-foreground'
                          : i === stepIdx
                            ? 'border border-primary text-primary'
                            : 'border text-muted-foreground',
                      )}
                    >
                      {i < stepIdx ? <Check className="h-3 w-3" /> : i + 1}
                    </span>
                    {translate(STEP_LABEL[s])}
                  </span>
                  {i < steps.length - 1 && <span className="h-px w-5 bg-border" aria-hidden="true" />}
                </li>
              ))}
            </ol>
          )}
        </DialogHeader>

        <div className="min-h-0 flex-1 overflow-y-auto px-6 py-5">
          {step === 'customize' && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">
                {translate('Set the values for this recipe. You can change them later too.')}
              </p>
              {baseFields.map((field) => (
                <FieldInput
                  key={field.path}
                  field={field}
                  value={baseValues[field.path]}
                  onChange={(v) => setBaseValues((prev) => ({ ...prev, [field.path]: v }))}
                />
              ))}
            </div>
          )}

          {step === 'addons' && (
            <div className="space-y-3">
              <p className="text-sm text-muted-foreground">
                {translate('Turn on extra capabilities. Each needs a higher plan and is optional.')}
              </p>
              {addons.map((addon) => {
                const on = selected.has(addon.key)
                return (
                  <div
                    key={addon.key}
                    className={cn(
                      'rounded-lg border p-4 transition-colors',
                      on && 'border-primary/40 bg-primary/5',
                    )}
                  >
                    <button
                      type="button"
                      onClick={() => toggleAddon(addon.key)}
                      aria-pressed={on}
                      className="flex w-full items-start gap-3 text-left"
                    >
                      <span
                        className={cn(
                          'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border',
                          on ? 'border-primary bg-primary text-primary-foreground' : 'border-input',
                        )}
                      >
                        {on && <Check className="h-3.5 w-3.5" aria-hidden="true" />}
                      </span>
                      <span className="min-w-0 flex-1">
                        <span className="flex flex-wrap items-center gap-2">
                          <span className="text-sm font-medium">{addon.label}</span>
                          <span
                            className={cn(
                              'inline-flex items-center rounded-full border px-2.5 py-0.5 text-[0.7rem] font-medium',
                              tierBadgeClass(addon.tier),
                            )}
                          >
                            {addon.tierLabel}
                          </span>
                        </span>
                        <span className="mt-1 block text-sm text-muted-foreground">{addon.adds}</span>
                      </span>
                    </button>
                    {on && (addon.fields?.length ?? 0) > 0 && (
                      <div className="mt-4 space-y-4 border-t pt-4 pl-8">
                        {(addon.fields ?? []).map((field) => (
                          <FieldInput
                            key={field.path}
                            field={field}
                            value={addonValues[field.path]}
                            onChange={(v) => setAddonValues((prev) => ({ ...prev, [field.path]: v }))}
                          />
                        ))}
                      </div>
                    )}
                  </div>
                )
              })}
            </div>
          )}

          {step === 'review' && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">
                {translate('Ready to apply. This creates everything in this recipe on your store.')}
              </p>
              <div className="rounded-lg border p-4">
                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                  {translate('This applies')}
                </p>
                <ul className="mt-2 space-y-1.5 text-sm">
                  <li className="flex items-center gap-2">
                    <Sparkles className="h-3.5 w-3.5 text-primary" aria-hidden="true" />
                    {recipe.title}
                  </li>
                  {selectedAddons.length > 0 ? (
                    addons
                      .filter((a) => selected.has(a.key))
                      .map((a) => (
                        <li key={a.key} className="flex items-center gap-2 text-muted-foreground">
                          <Check className="h-3.5 w-3.5 text-primary" aria-hidden="true" />
                          {a.label}
                          <span
                            className={cn(
                              'inline-flex items-center rounded-full border px-2 py-0.5 text-[0.65rem] font-medium',
                              tierBadgeClass(a.tier),
                            )}
                          >
                            {a.tierLabel}
                          </span>
                        </li>
                      ))
                  ) : (
                    <li className="text-xs text-muted-foreground">{translate('No add-ons selected.')}</li>
                  )}
                </ul>
              </div>
              {errorMessage && <p className="text-sm text-destructive">{errorMessage}</p>}
              {needsUpgrade && upgradeAddon && (
                <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm">
                  <p className="font-medium text-amber-700 dark:text-amber-400">
                    {translate('This needs a higher plan')}
                  </p>
                  <p className="mt-1 text-muted-foreground">
                    {upgradeAddon.label} {translate('is included on')} {upgradeAddon.tierLabel}
                    {translate('. Upgrade your plan to apply it, or turn it off to apply the rest.')}
                  </p>
                </div>
              )}
            </div>
          )}
        </div>

        <div className="flex items-center justify-between gap-3 border-t px-6 py-4">
          <Button
            variant="ghost"
            disabled={stepIdx === 0 || applying}
            onClick={() => setStepIdx((i) => Math.max(0, i - 1))}
          >
            <ArrowLeft className="mr-1.5 h-4 w-4" aria-hidden="true" />
            {translate('Back')}
          </Button>
          {!isLast ? (
            <Button onClick={() => setStepIdx((i) => Math.min(steps.length - 1, i + 1))}>
              {translate('Next')}
              <ArrowRight className="ml-1.5 h-4 w-4" aria-hidden="true" />
            </Button>
          ) : needsUpgrade && upgradeAddon ? (
            <Button asChild>
              <a
                href={upgradeUrl(isWordPress, upgradeAddon.tier)}
                target="_blank"
                rel="noreferrer"
              >
                {translate('Upgrade to')} {upgradeAddon.tierLabel}
                <ArrowRight className="ml-1.5 h-4 w-4" aria-hidden="true" />
              </a>
            </Button>
          ) : (
            <Button onClick={handleApply} disabled={applying}>
              {applying ? translate('Applying…') : translate('Apply recipe')}
            </Button>
          )}
        </div>
      </DialogContent>
    </Dialog>
  )
}

function FieldInput({
  field,
  value,
  onChange,
}: {
  field: CatalogCustomizableField | import('@service/api/catalog').EnhancementField
  value: string | number
  onChange: (value: string | number) => void
}) {
  const { translate } = useTranslation()
  const options = 'options' in field ? field.options : undefined

  return (
    <div className="space-y-1">
      <label className="text-sm font-medium">{translate(field.label)}</label>
      {field.type === 'select' && options ? (
        <Select value={String(value)} onValueChange={(v) => onChange(v)}>
          <SelectTrigger>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {options.map((option) => (
              <SelectItem key={String(option.value)} value={String(option.value)}>
                {option.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      ) : (
        <div className="relative">
          <Input
            type={field.type === 'number' ? 'number' : 'text'}
            value={value ?? ''}
            min={field.min}
            max={field.max}
            onChange={(e) => onChange(field.type === 'number' ? e.target.valueAsNumber : e.target.value)}
            className={field.suffix ? 'pr-12' : undefined}
          />
          {field.suffix && (
            <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">
              {field.suffix}
            </span>
          )}
        </div>
      )}
      {field.description && (
        <p className="text-xs text-muted-foreground">{translate(field.description)}</p>
      )}
    </div>
  )
}
