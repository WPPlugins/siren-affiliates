import type { ReactNode } from 'react'
import type { Collaborator } from '@core/types/collaborator'
import type { FilterItem } from '@service/components/data-table/FilterContextBanner'

/** What the collaborator list adds in a paid edition. */
export interface ListExtras {
  request: { query?: Record<string, number>, extraFields?: string[] }
  key: string
  chip: FilterItem | null
  control: ReactNode
  badge: (collaborator: Collaborator) => ReactNode
  emptyMessage: string | null
}

/**
 * The free plugin's stand-in for what a paid edition adds to the
 * collaborator list (see lite-paid-sources.json). It adds nothing, so the
 * list holds everyone and says so in its own words.
 */
export function useListExtras(): ListExtras {
  return { request: {}, key: '', chip: null, control: null, badge: () => null, emptyMessage: null }
}
