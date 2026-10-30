import { Checkbox, Label } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { Property } from '@service/api/properties'

export interface PropertyPickerProps {
  /** Every Property to choose from. */
  properties: Property[]
  /**
   * The chosen Properties, or null for every Property. A picker that does not
   * offer "Every property" never gets null.
   */
  value: number[] | null
  onChange: (value: number[] | null) => void
  /** Offer "Every property" as the first choice. */
  allowAll?: boolean
  /** Names the group for a screen reader. */
  label: string
  /** Disables every choice. */
  disabled?: boolean
  /** Prefix for the checkbox ids and test ids, so two pickers on a screen stay apart. */
  idPrefix?: string
}

/**
 * A checklist of Properties. Programs, currencies, collaborators, member
 * access and API keys all choose Properties, so they all choose them the same
 * way.
 *
 * With "Every property" on, the Properties below are dimmed and the value is
 * null. Turning it off starts from no Property chosen, so the person chooses
 * which.
 */
export function PropertyPicker({
  properties,
  value,
  onChange,
  allowAll = false,
  label,
  disabled = false,
  idPrefix = 'property-picker',
}: PropertyPickerProps) {
  const { translate } = useTranslation()
  const everyProperty = value === null
  const chosen = value ?? []

  const toggle = (id: number, on: boolean) => {
    const next = on ? [...chosen, id] : chosen.filter((existing) => existing !== id)

    onChange([...new Set(next)].sort((a, b) => a - b))
  }

  return (
    <fieldset className="space-y-2" aria-label={translate(label)} data-testid={`${idPrefix}-group`}>
      {allowAll ? (
        <div className="flex items-center gap-2">
          <Checkbox
            id={`${idPrefix}-all`}
            checked={everyProperty}
            disabled={disabled}
            onCheckedChange={(on) => onChange(on === true ? null : [])}
          />
          <Label htmlFor={`${idPrefix}-all`} className="font-medium">
            {translate('Every property')}
          </Label>
        </div>
      ) : null}

      <ul className={everyProperty ? 'space-y-2 opacity-50' : 'space-y-2'}>
        {properties.map((property) => (
          <li key={property.id} className="flex items-start gap-2">
            <Checkbox
              id={`${idPrefix}-${property.id}`}
              checked={everyProperty || chosen.includes(property.id)}
              disabled={disabled || everyProperty}
              onCheckedChange={(on) => toggle(property.id, on === true)}
            />
            <Label htmlFor={`${idPrefix}-${property.id}`} className="font-normal leading-tight">
              <span className="break-words">{property.name}</span>
              {property.siteUrl ? (
                <span className="block break-all text-xs text-muted-foreground">{property.siteUrl}</span>
              ) : null}
            </Label>
          </li>
        ))}
      </ul>

      {properties.length === 0 ? (
        <p className="text-sm text-muted-foreground">{translate('There are no properties yet.')}</p>
      ) : null}
    </fieldset>
  )
}
