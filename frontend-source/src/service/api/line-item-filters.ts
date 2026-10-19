import { api } from './client'

/** Whether the organization's sales can carry product categories. */
export interface CategoryFilterSupport {
  available: boolean
  /** The sources that can send categories: a connected WordPress store, or an API key that forwards sales. */
  sources: Array<'wordpress' | 'api'>
}

/**
 * Siren Cloud only. A WordPress site's own store always sends categories, so
 * the WordPress build never asks.
 */
export const lineItemFiltersApi = {
  categorySupport: () => api.get<CategoryFilterSupport>('/line-item-filters/categories'),
}
