import {
  Checkbox,
  Label,
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from '@service/components/ui'
import { HelpIcon } from '@service/components/help'
import type { RegistryOption } from '@core/types/registry'

interface CustomerFilterSelectorProps {
  /** Available filters from the registry endpoint. */
  options: RegistryOption[]
  /** Currently enabled filter ids. */
  selected: string[]
  /** Called with the next enabled id list when a checkbox toggles. */
  onChange: (next: string[]) => void
  /** Whether the options are still loading. */
  loading?: boolean
  /** Message shown when there are no available filters (e.g. lower tiers). */
  emptyText?: string
  /** Prefix for checkbox element ids, so multiple selectors on a page stay unique. */
  idPrefix?: string
}

/**
 * Renders a checkbox group of registry-backed engagement (customer) filters. Each filter is
 * identified by registry id; checking a box adds its id to `selected`, clearing removes it.
 * The filter's description is surfaced as a hover tooltip on an info icon next to its name,
 * rather than inline, to keep the filter list compact.
 *
 * Sibling of {@see RegistryActionSelector} (the post-conversion/post-allocation action group);
 * this variant adds the per-item tooltip.
 */
export function CustomerFilterSelector({
  options,
  selected,
  onChange,
  loading = false,
  emptyText = 'No customer filters are available on your plan.',
  idPrefix = 'customer-filter',
}: CustomerFilterSelectorProps) {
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
    <TooltipProvider delayDuration={300}>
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
              <Label htmlFor={inputId} className="font-normal flex items-center">
                {option.name}
                {option.description && (
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <HelpIcon className="ml-1.5 inline-block align-middle" />
                    </TooltipTrigger>
                    <TooltipContent
                      side="right"
                      className="max-w-xs bg-popover text-popover-foreground border shadow-md p-3"
                    >
                      <p className="text-xs text-muted-foreground leading-relaxed">
                        {option.description}
                      </p>
                    </TooltipContent>
                  </Tooltip>
                )}
              </Label>
            </div>
          )
        })}
      </div>
    </TooltipProvider>
  )
}
