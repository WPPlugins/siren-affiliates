import { Checkbox, Label } from '@service/components/ui'
import type { RegistryOption } from '@core/types/registry'

interface RegistryActionSelectorProps {
  /** Available action types from the registry endpoint. */
  options: RegistryOption[]
  /** Currently selected action type ids. */
  selected: string[]
  /** Called with the next selected id list when a checkbox toggles. */
  onChange: (next: string[]) => void
  /** Whether the options are still loading. */
  loading?: boolean
  /** Message shown when there are no available options (e.g. lower tiers). */
  emptyText?: string
  /** Prefix for checkbox element ids, so multiple selectors on a page stay unique. */
  idPrefix?: string
}

/**
 * Renders a checkbox group of registry-backed "actions" (post-conversion actions for programs,
 * post-allocation actions for distributors). The set is identified by registry id; selecting a
 * box adds its id to `selected`, clearing removes it.
 *
 * When `options` is empty the group renders its empty state rather than disappearing — on tiers
 * where no strategy is registered the operator still sees the surface exists.
 */
export function RegistryActionSelector({
  options,
  selected,
  onChange,
  loading = false,
  emptyText = 'No actions are available on your plan.',
  idPrefix = 'action',
}: RegistryActionSelectorProps) {
  if (loading) {
    return <p className="text-sm text-muted-foreground">Loading…</p>
  }

  if (options.length === 0) {
    return <p className="text-sm text-muted-foreground">{emptyText}</p>
  }

  const toggle = (id: string, checked: boolean) => {
    if (checked) {
      if (!selected.includes(id)) onChange([...selected, id])
    } else {
      onChange(selected.filter((value) => value !== id))
    }
  }

  return (
    <div className="space-y-3">
      {options.map((option) => {
        const inputId = `${idPrefix}-${option.id}`
        return (
          <div key={option.id} className="flex items-start space-x-2">
            <Checkbox
              id={inputId}
              checked={selected.includes(option.id)}
              onCheckedChange={(checked) => toggle(option.id, checked === true)}
            />
            <div className="flex-1 space-y-0.5">
              <Label htmlFor={inputId} className="font-normal">
                {option.name}
              </Label>
              {option.description && (
                <p className="text-sm text-muted-foreground">{option.description}</p>
              )}
            </div>
          </div>
        )
      })}
    </div>
  )
}
