import { api } from './client'
import type { TriggerEventDetail, TriggerEventList } from '@core/types/trigger-event'

export const triggerEventsApi = {
  /** Every event this setup supports, and every one it could. */
  list: () => api.get<TriggerEventList>('/engagements/events'),

  /** One event, with how to trigger it. */
  get: (id: string) => api.get<TriggerEventDetail>(`/engagements/events/${encodeURIComponent(id)}`),
}
