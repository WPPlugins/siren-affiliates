import { useEffect, useMemo, useState } from 'react'
import type { CatalogRecipe, RecipeEnhancement, TierId } from '@service/api/catalog'
import type { RecipeData, ValidationError } from '@service/api/recipes'
import { autofulfillersApi } from '@service/api/autofulfillers'
import { usePlatform } from '@service/contexts/platform'
import { fill } from '@service/i18n'
import { isAddonSupported } from '@service/recipes/addon-support'
import { isEnhancementApplicable, type EnhancementKey } from '@service/recipes/enhancements'
import { catalogDefaults } from '@service/stores/recipes'
import type { FormRequirement } from '@service/utils/form-requirements'
import type { FulfillmentMethod } from '@core/types/autofulfiller'
import { buildApplyPayloadWithAddons, tierOrder, type SelectedAddon } from '../catalog-taxonomy'
import { isEmptyValue } from './RecipeCustomizeStep'

type Values = Record<string, string | number>
type Translate = (text: string) => string

/** The plan refusal's code, which belongs on Choose add-ons. */
export const PLAN_UPGRADE_REQUIRED = 'PLAN_UPGRADE_REQUIRED'

/** The step a refusal of the customized recipe opens: add-ons for a plan refusal when that step shows, else Customize when it shows. */
export function stepForCatalogRefusal(errors: ValidationError[], hasCustomize: boolean, hasAddons: boolean): 'customize' | 'addons' | null {
  if (hasAddons && errors.some((error) => error.code === PLAN_UPGRADE_REQUIRED)) return 'addons'
  if (hasCustomize) return 'customize'
  return hasAddons ? 'addons' : null
}

/** How a value reads on Review: "40 USD", "8%", or a select option's label. */
export function valueLine(field: { suffix?: string; options?: { label: string; value: string | number }[] }, value: string | number | undefined): string {
  const option = field.options?.find((each) => String(each.value) === String(value))
  if (option) return option.label
  const shown = isEmptyValue(value) ? '' : String(value)
  if (!field.suffix) return shown
  return field.suffix.trim() === '%' ? `${shown}%` : `${shown} ${field.suffix}`
}

interface RangedField {
  label: string
  type: string
  min?: number
  max?: number
}

/** "a bonus rate", or "an affiliate rate": a field's label as the object of "Enter". */
function labelObject(label: string, translate: Translate): string {
  const lower = label.toLowerCase()
  return fill(/^[aeiou]/.test(lower) ? translate('an {label}') : translate('a {label}'), { label: lower })
}

/**
 * What a typed value still needs, as the card's prompt, or null when it's
 * fine: "Enter a bonus rate" for an empty field, and, for a number outside
 * the range the recipe declares, "Enter a bonus rate from 1 to 50", "... of
 * at least 1" or "... of 50 or less".
 */
export function valueNeed(field: RangedField, value: string | number | undefined, translate: Translate): string | null {
  const object = labelObject(translate(field.label), translate)
  if (isEmptyValue(value)) return fill(translate('Enter {object}'), { object })
  if (field.type !== 'number') return null
  const number = Number(value)
  const below = field.min !== undefined && number < field.min
  const above = field.max !== undefined && number > field.max
  if (!below && !above && !Number.isNaN(number)) return null
  if (field.min !== undefined && field.max !== undefined) return fill(translate('Enter {object} from {min} to {max}'), { object, min: field.min, max: field.max })
  if (field.min !== undefined) return fill(translate('Enter {object} of at least {min}'), { object, min: field.min })
  return fill(translate('Enter {object} of {max} or less'), { object, max: field.max ?? '' })
}

/** The range hint under a number field: "1 to 50", "At least 1", "50 or less", or null with no range. */
export function rangeHint(field: RangedField, translate: Translate): string | null {
  if (field.type !== 'number') return null
  if (field.min !== undefined && field.max !== undefined) return fill(translate('{min} to {max}'), { min: field.min, max: field.max })
  if (field.min !== undefined) return fill(translate('At least {min}'), { min: field.min })
  if (field.max !== undefined) return fill(translate('{max} or less'), { max: field.max })
  return null
}

/** The add-ons that bind what they create to the recipe's own programs. */
const BINDS_TO_PROGRAMS: string[] = ['collaboratorGroup']

function payloadOf(entry: CatalogRecipe): Record<string, unknown> {
  return (typeof entry.payload === 'string' ? JSON.parse(entry.payload) : entry.payload) as Record<string, unknown>
}

/**
 * Whether the recipe takes its program from a choice: it has no programs of
 * its own and asks for a program or program group on the records step.
 */
function takesProgramFromChoice(payload: Record<string, unknown>): boolean {
  const own = payload.programs
  if (typeof own === 'object' && own !== null && Object.keys(own).length > 0) return false
  const variables = payload.variables
  if (typeof variables !== 'object' || variables === null) return false
  return Object.values(variables).some((variable) => {
    const type = (variable as { type?: unknown } | null)?.type
    return type === 'program' || type === 'programGroup'
  })
}

/**
 * The add-ons the wizard holds back from a recipe that takes its program from
 * a choice: each one that would bind to that program. Binding a new record to
 * the chosen program would change a program the merchant already runs, and
 * the server refuses a variable in that binding.
 */
export function withheldAddons(entry: CatalogRecipe, methods: FulfillmentMethod[] | null): RecipeEnhancement[] {
  const payload = payloadOf(entry)
  if (!takesProgramFromChoice(payload)) return []
  return (entry.enhancements ?? []).filter((addon) => BINDS_TO_PROGRAMS.includes(addon.key) && isAddonSupported(addon.key, methods))
}

/** The add-ons the wizard offers for an entry: the ones its payload can take and the site can run, as the catalog modal chose them, less the ones held back. */
export function offeredAddons(entry: CatalogRecipe, methods: FulfillmentMethod[] | null): RecipeEnhancement[] {
  const payload = payloadOf(entry)
  const held = withheldAddons(entry, methods).map((addon) => addon.key)
  return (entry.enhancements ?? []).filter(
    (addon) => !held.includes(addon.key) && isEnhancementApplicable(payload, addon.key as EnhancementKey) && isAddonSupported(addon.key, methods),
  )
}

/**
 * The catalog steps' state for the import wizard (packet B1): the values, the
 * add-ons turned on and their values, each from the catalog's defaults, what
 * each step still needs, and the refusals of the customized recipe that sit
 * on a value. With no catalog entry it offers nothing and needs nothing.
 */
export function useCatalogCustomization(entry: CatalogRecipe | null, translate: Translate) {
  const { tier } = usePlatform()

  // Which payout methods work here. The store-credit add-on hides where nothing can redeem credit.
  const [methods, setMethods] = useState<FulfillmentMethod[] | null>(null)
  useEffect(() => {
    if (!entry || !import.meta.env.FEATURE_AUTOFULFILLERS) return
    let cancelled = false
    autofulfillersApi
      .getMethods()
      .then((loaded) => {
        if (!cancelled) setMethods(Array.isArray(loaded) ? loaded : null)
      })
      .catch(() => {})
    return () => {
      cancelled = true
    }
  }, [entry])

  const fields = useMemo(() => entry?.customizableFields ?? [], [entry])
  const addons = useMemo(() => (entry ? offeredAddons(entry, methods) : []), [entry, methods])
  const withheld = useMemo(() => (entry ? withheldAddons(entry, methods) : []), [entry, methods])

  const [values, setValues] = useState<Values>(() => (entry ? catalogDefaults(entry) : {}))
  const [selected, setSelected] = useState<string[]>([])
  const [addonValues, setAddonValues] = useState<Values>(() =>
    Object.fromEntries((entry?.enhancements ?? []).flatMap((addon) => addon.fields ?? []).map((field) => [field.path, field.default])),
  )

  // A refused value counts as missing until the person changes it.
  const [refused, setRefused] = useState<{ errors: Record<string, string>; values: Values; others: ValidationError[] }>({ errors: {}, values: {}, others: [] })

  const chosen = addons.filter((addon) => selected.includes(addon.key))
  const chosenAddons: SelectedAddon[] = chosen.map((addon) => ({ key: addon.key as EnhancementKey, fields: addon.fields ?? [] }))
  const current: Values = { ...values, ...addonValues }

  const installOrder = tier ? tierOrder(tier as TierId) : null
  /** An add-on turned on above the site's plan, which the import can't bring in. */
  const overPlan = (addon: RecipeEnhancement) => installOrder !== null && selected.includes(addon.key) && tierOrder(addon.tier as TierId) > installOrder

  const fieldErrors = Object.fromEntries(Object.entries(refused.errors).filter(([path]) => current[path] === refused.values[path]))

  // A value the person typed outside the recipe's range, or left empty, is a
  // need in its own words. A value the server refused counts too, in the
  // server's words on the field, with the card asking for a new value.
  const refusedNeed = (field: RangedField & { path: string }): FormRequirement => ({
    key: `field:${field.path}`,
    message: fill(translate('Enter another {label}'), { label: translate(field.label).toLowerCase() }),
    targetId: 'sec-customize',
  })
  const typedNeed = (field: RangedField & { path: string }, value: string | number | undefined, targetId: string): FormRequirement[] => {
    const need = valueNeed(field, value, translate)
    return need === null ? [] : [{ key: `field:${field.path}`, message: need, targetId }]
  }
  const addonFields = chosen.flatMap((addon) => addon.fields ?? [])
  const customizeNeeds: FormRequirement[] = [
    ...fields.flatMap((field) => {
      const typed = typedNeed(field, values[field.path], 'sec-customize')
      return typed.length > 0 ? typed : fieldErrors[field.path] !== undefined ? [refusedNeed(field)] : []
    }),
    // A refused add-on value brings the person back to Customize, as before.
    ...addonFields.filter((field) => fieldErrors[field.path] !== undefined && valueNeed(field, addonValues[field.path], translate) === null).map(refusedNeed),
  ]
  const addonNeeds: FormRequirement[] = [
    ...chosen.filter(overPlan).map((addon) => ({ key: `addon:${addon.key}`, message: translate('Turn this off or upgrade'), targetId: `sec-addon-${addon.key}` })),
    ...chosen.flatMap((addon) => (addon.fields ?? []).flatMap((field) => typedNeed(field, addonValues[field.path], `sec-addon-${addon.key}`))),
  ]

  return {
    fields,
    addons,
    /** Add-ons held back because the recipe takes its program from a choice. The wizard says why, on the add-ons step or, without one, on Customize. */
    withheld,
    values,
    addonValues,
    selected,
    chosen,
    overPlan,
    fieldErrors,
    /** Refusals that sit on no value and aren't a plan's, for Customize's alert list. */
    otherErrors: refused.others.filter((error) => error.code !== PLAN_UPGRADE_REQUIRED),
    planErrors: refused.others.filter((error) => error.code === PLAN_UPGRADE_REQUIRED),
    needs: { customize: customizeNeeds, addons: addonNeeds },
    /** The footer's sentence for a need whose prompt alone wouldn't name the thing, by its key. */
    sentences: Object.fromEntries(
      chosen.filter(overPlan).map((addon) => [`addon:${addon.key}`, fill(translate('Turn off {addon} or upgrade your plan.'), { addon: addon.label })]),
    ) as Record<string, string>,
    setValue: (path: string, value: string | number) => setValues((now) => ({ ...now, [path]: value })),
    setAddonValue: (path: string, value: string | number) => setAddonValues((now) => ({ ...now, [path]: value })),
    toggle: (key: string) => setSelected((now) => (now.includes(key) ? now.filter((each) => each !== key) : [...now, key])),
    /** The recipe as the person customized it. */
    build: (): RecipeData | null => (entry ? buildApplyPayloadWithAddons(entry, values, chosenAddons, addonValues) : null),
    /** Keeps a refusal of the customized recipe: each error on a value's path on that value, the rest apart. */
    recordRefusal: (errors: ValidationError[]) => {
      const paths = new Set([...fields, ...chosen.flatMap((addon) => addon.fields ?? [])].map((field) => field.path))
      const onValues = errors.filter((error) => paths.has(error.path))
      setRefused({
        errors: Object.fromEntries(onValues.map((error) => [error.path, error.humanMessage ?? error.message])),
        values: { ...current },
        others: errors.filter((error) => !paths.has(error.path)),
      })
    },
    /** Forgets the last refusal, once the server took the recipe. */
    clearRefusal: () => setRefused({ errors: {}, values: {}, others: [] }),
  }
}

export type CatalogCustomization = ReturnType<typeof useCatalogCustomization>
