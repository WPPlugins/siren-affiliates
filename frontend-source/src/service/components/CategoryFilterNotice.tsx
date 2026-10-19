import { Info, AlertTriangle } from 'lucide-react'
import { useTranslation } from '@service/i18n'

interface CategoryFilterNoticeProps {
  /** True when the record already filters by category, so the filter stays on screen. */
  inUse: boolean
}

/**
 * Says why the category filter is missing, or why the one in use pays
 * nothing, for an org whose sales carry no product categories.
 */
export function CategoryFilterNotice({ inUse }: CategoryFilterNoticeProps) {
  const { translate } = useTranslation()

  if (inUse) {
    return (
      <div
        className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
        data-testid="category-filter-unsupported"
        role="alert"
      >
        <AlertTriangle className="mt-0.5 h-3.5 w-3.5 flex-shrink-0" />
        <span>
          {translate('None of your sales sources send product categories, so this filter matches no sale and nothing is paid. Remove it, or connect a WordPress store that sends categories.')}
        </span>
      </div>
    )
  }

  return (
    <div
      className="flex items-start gap-2 rounded-md border bg-muted/40 p-3 text-xs text-muted-foreground"
      data-testid="category-filter-hidden"
    >
      <Info className="mt-0.5 h-3.5 w-3.5 flex-shrink-0" />
      <span>
        {translate('Category filters need sales that carry product categories, such as orders from a connected WordPress store. Stripe and Shopify orders arrive without categories, so a category filter here would pay nothing.')}
      </span>
    </div>
  )
}
