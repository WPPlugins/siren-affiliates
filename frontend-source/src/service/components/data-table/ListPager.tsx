import { Button } from '@service/components/ui'
import { useTranslation } from '@service/i18n'

export interface ListPagerProps {
  /** The page on screen, from 1. */
  page: number
  perPage: number
  /** Rows in the whole list, across every page. */
  total: number
  onPageChange: (page: number) => void
  disabled?: boolean
}

/**
 * Previous and Next under a list, with the range on screen. A list that fits
 * on one page shows nothing.
 */
export function ListPager({ page, perPage, total, onPageChange, disabled = false }: ListPagerProps) {
  const { translate } = useTranslation()
  const totalPages = Math.max(1, Math.ceil(total / perPage))

  if (total <= perPage) {
    return null
  }

  const first = (page - 1) * perPage + 1
  const last = Math.min(page * perPage, total)

  return (
    <nav className="flex flex-wrap items-center justify-between gap-2 mt-4" aria-label={translate('Pages')}>
      <p className="text-sm text-muted-foreground">
        Showing {first} to {last} of {total}
      </p>
      <div className="flex gap-2">
        <Button variant="outline" size="sm" disabled={disabled || page <= 1} onClick={() => onPageChange(page - 1)}>
          {translate('Previous')}
        </Button>
        <Button
          variant="outline"
          size="sm"
          disabled={disabled || page >= totalPages}
          onClick={() => onPageChange(page + 1)}
        >
          {translate('Next')}
        </Button>
      </div>
    </nav>
  )
}
