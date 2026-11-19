import { useId, type ReactNode } from 'react'
import type { CatalogCustomizableField, EnhancementField } from '@service/api/catalog'
import { EditorSectionCard } from '@service/components/editor/EditorSectionCard'
import { Input, Label, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { FormRequirement } from '@service/utils/form-requirements'
import { rangeHint } from './useCatalogCustomization'

export interface RecipeCustomizeStepProps {
  /** The catalog entry's customizable fields, in catalog order. */
  fields: CatalogCustomizableField[]
  /** The value of each field by its path, starting from the field's default. */
  values: Record<string, string | number>
  /** A refusal's `humanMessage` by field path, from the server's check of the customized recipe. */
  errors: Record<string, string>
  /** What the press found missing, in main's needs shape, so the card can wear its prompt. */
  missing: FormRequirement[]
  onChange: (path: string, value: string | number) => void
  /** The card's title, "Your values" when left out. The step heading above it names the step. */
  title?: string
}

/**
 * The catalog recipe's values as one card: the wizard's Customize the recipe
 * step, and the values on Cloud onboarding's review (packets B1 and B3).
 *
 * One EditorSectionCard, variant `step`, `id` `customize` (rendered
 * `sec-customize`), titled `title` or "Your values". Inside, each field is a `FieldInput`:
 * label, default, suffix, select options and description as the catalog
 * gives them. A field with an entry in `errors` shows the message under its
 * input in a `role="alert"` paragraph that the input names with
 * `aria-describedby`. Once a press finds a field empty, outside the recipe's
 * range or refused, the card wears `valuesCardPrompt()`: that need's own
 * words for one, such as "Enter a bonus rate from 1 to 50", or "Fix each
 * highlighted value" for several, each then shown under its field. A number
 * field with a range shows it as a hint, such as "1 to 50".
 */
export function RecipeCustomizeStep({ fields, values, errors, missing, onChange, title }: RecipeCustomizeStepProps): ReactNode {
  const { translate } = useTranslation()

  return (
    <EditorSectionCard
      id="customize"
      title={title ?? translate('Your values')}
      summary=""
      open
      onOpenChange={() => {}}
      variant="step"
      needs={valuesCardPrompt(missing, 'customize', translate)}
    >
      <div className="space-y-4">
        {fields.map((field) => (
          <FieldInput
            key={field.path}
            field={field}
            value={values[field.path]}
            error={errors[field.path] ?? fieldNeedShown(missing, 'customize', field.path)}
            onChange={(value) => onChange(field.path, value)}
          />
        ))}
      </div>
    </EditorSectionCard>
  )
}

function cardNeeds(missing: FormRequirement[], sectionKey: string): FormRequirement[] {
  return missing.filter((requirement) => !requirement.step && requirement.targetId === `sec-${sectionKey}`)
}

/**
 * The prompt a card of values wears: the one need's own words, such as
 * "Enter a bonus rate from 1 to 50", or "Fix each highlighted value" when
 * several fields on the card need one.
 */
export function valuesCardPrompt(missing: FormRequirement[], sectionKey: string, translate: (text: string) => string): string | undefined {
  const needs = cardNeeds(missing, sectionKey)
  if (needs.length > 1) return translate('Fix each highlighted value')
  return needs[0]?.message
}

/** A field's need, shown under it when its card holds several, so each one is named. With one, the card's prompt already says it. */
export function fieldNeedShown(missing: FormRequirement[], sectionKey: string, path: string): string | undefined {
  const needs = cardNeeds(missing, sectionKey)
  return needs.length > 1 ? needs.find((need) => need.key === `field:${path}`)?.message : undefined
}

/** Whether a field holds nothing, such as a number input someone cleared. */
export function isEmptyValue(value: string | number | undefined): boolean {
  return value === undefined || value === '' || (typeof value === 'number' && Number.isNaN(value))
}

/** One catalog value: a number, text or select input with its label, suffix and description. */
export function FieldInput({
  field,
  value,
  error,
  onChange,
}: {
  field: CatalogCustomizableField | EnhancementField
  value: string | number
  /** The server's refusal of this value, or what a press found it needs, shown under the input and read with it. */
  error?: string
  onChange: (value: string | number) => void
}) {
  const { translate } = useTranslation()
  const options = 'options' in field ? field.options : undefined
  const errorId = useId()
  const hintId = useId()
  const hint = rangeHint(field, translate)
  // The input reads its error when it has one, else its range.
  const describedBy = error ? errorId : hint ? hintId : undefined

  return (
    <div className="space-y-1">
      <Label htmlFor={`field-${field.path}`}>{translate(field.label)}</Label>
      {field.type === 'select' && options ? (
        <Select value={String(value)} onValueChange={(v) => onChange(v)}>
          <SelectTrigger id={`field-${field.path}`} aria-describedby={describedBy} aria-invalid={error ? true : undefined}>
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
            id={`field-${field.path}`}
            type={field.type === 'number' ? 'number' : 'text'}
            value={isEmptyValue(value) ? '' : value}
            min={field.min}
            max={field.max}
            aria-describedby={describedBy}
            aria-invalid={error ? true : undefined}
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
      {hint ? (
        <p id={hintId} className="text-xs text-muted-foreground">
          {hint}
        </p>
      ) : null}
      {error ? (
        <p id={errorId} role="alert" className="text-sm font-medium text-amber-800 dark:text-amber-200">
          {error}
        </p>
      ) : null}
      {field.description && <p className="text-xs text-muted-foreground">{translate(field.description)}</p>}
    </div>
  )
}
