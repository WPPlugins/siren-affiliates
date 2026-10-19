import { useEffect, useState } from 'react'
import { usePlatform } from '@service/contexts/platform'
import { lineItemFiltersApi } from '@service/api/line-item-filters'

interface CategoryFilterSupportState {
  /** False when no source of the org's sales can send product categories. */
  available: boolean
  loaded: boolean
}

/** One answer per page load. The sources an org has rarely change while an editor is open. */
let pending: Promise<boolean> | null = null

function load(): Promise<boolean> {
  if (pending === null) {
    pending = lineItemFiltersApi
      .categorySupport()
      .then(result => result.available !== false)
      // An answer that cannot be read keeps the filter, as it always was.
      .catch(() => true)
  }

  return pending
}

/** For tests: forget the cached answer. */
export function resetCategoryFilterSupport(): void {
  pending = null
}

/**
 * Whether the editor should offer the line-item category filter.
 *
 * A category-limited program or reward pool matches only lines that carry a
 * category. On Siren Cloud, Stripe and Shopify orders carry none, so the
 * filter would make the program pay nothing. The server says whether any of
 * the org's sources can send categories. A WordPress site's store always can.
 */
export function useCategoryFilterSupport(): CategoryFilterSupportState {
  const { isWordPress } = usePlatform()
  const [state, setState] = useState<CategoryFilterSupportState>(
    isWordPress ? { available: true, loaded: true } : { available: true, loaded: false },
  )

  useEffect(() => {
    if (isWordPress) return

    let active = true
    load().then(available => {
      if (active) setState({ available, loaded: true })
    })

    return () => {
      active = false
    }
  }, [isWordPress])

  return state
}
