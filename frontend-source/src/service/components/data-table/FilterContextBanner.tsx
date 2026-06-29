import { X } from 'lucide-react'
import { Button } from '@service/components/ui'
import { useTranslation } from '@service/i18n'

export interface FilterItem {
  key: string
  label: string
  value: string
  displayValue: string
  onRemove?: () => void
}

export interface FilterContextBannerProps {
  filters: FilterItem[]
  onClearAll?: () => void
}

export function FilterContextBanner({
  filters,
  onClearAll,
}: FilterContextBannerProps) {
  const { translate } = useTranslation()
  const activeFilters = filters.filter((f) => f.value && f.value !== 'all')

  if (activeFilters.length === 0) {
    return null
  }

  return (
    <div className="flex items-center gap-2 flex-wrap text-sm text-muted-foreground mb-2">
      <span>{translate('Filtered by:')}</span>
      {activeFilters.map((filter) => (
        <span
          key={filter.key}
          className="inline-flex items-center gap-1 px-2 py-0.5 bg-muted rounded-md"
        >
          <span className="font-medium">{filter.label}:</span>
          <span>{filter.displayValue}</span>
          {filter.onRemove && (
            <button
              onClick={filter.onRemove}
              className="ml-1 hover:text-foreground"
            >
              <X className="h-3 w-3" />
              <span className="sr-only">Remove filter</span>
            </button>
          )}
        </span>
      ))}
      {onClearAll && activeFilters.length > 1 && (
        <Button
          variant="ghost"
          size="sm"
          onClick={onClearAll}
          className="h-6 px-2 text-xs"
        >
          {translate('Clear all')}
        </Button>
      )}
    </div>
  )
}

FilterContextBanner.displayName = 'FilterContextBanner'
