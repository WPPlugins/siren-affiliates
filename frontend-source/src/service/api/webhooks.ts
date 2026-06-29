import { api } from './client'
import type {
  WebhookSubscription,
  CreateWebhookInput,
  CreateWebhookResponse,
  UpdateWebhookInput,
  WebhookDelivery,
} from '@core/types/webhook'

export const webhooksApi = {
  list: () => api.get<WebhookSubscription[]>('/webhooks'),

  get: (id: number) => api.get<WebhookSubscription>(`/webhooks/${id}`),

  create: (input: CreateWebhookInput) => api.post<CreateWebhookResponse>('/webhooks', input),

  update: (id: number, input: UpdateWebhookInput) => api.put<WebhookSubscription>(`/webhooks/${id}`, input),

  delete: (id: number) => api.delete<{ success: boolean }>(`/webhooks/${id}`),

  listDeliveries: (webhookId: number) => api.get<WebhookDelivery[]>(`/webhooks/${webhookId}/deliveries`),
}
