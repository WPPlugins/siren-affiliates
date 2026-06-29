export interface WebhookSubscription {
  id: number
  targetUrl: string
  events: string[]
  status: 'active' | 'paused'
  description: string
  dateCreated: string
  dateModified: string
}

export interface CreateWebhookInput {
  targetUrl: string
  events: string[]
  description?: string
}

export interface CreateWebhookResponse extends WebhookSubscription {
  signingSecret: string
}

export interface UpdateWebhookInput {
  targetUrl?: string
  events?: string[]
  status?: 'active' | 'paused'
  description?: string
}

export interface WebhookDelivery {
  id: number
  webhookSubscriptionId: number
  eventType: string
  eventId: string
  payload: Record<string, unknown>
  status: 'pending' | 'delivered' | 'failed'
  attemptCount: number
  httpStatusCode: number | null
  responseBody: string | null
  errorMessage: string | null
  nextRetryAt: string | null
  deliveredAt: string | null
  dateCreated: string
  dateModified: string
}

/** JSON manifest format for importing/exporting webhook configuration. */
export interface WebhookManifest {
  targetUrl: string
  events: string[]
  description?: string
}

export interface WebhookEventDefinition {
  event: string
  category: string
  label: string
}
