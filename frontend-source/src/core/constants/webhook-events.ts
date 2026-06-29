import type { WebhookEventDefinition } from '@core/types/webhook'

/** Webhook events grouped by domain category. */
export const WEBHOOK_EVENT_CATEGORIES: Record<string, WebhookEventDefinition[]> = {
  Collaborators: [
    { event: 'collaborator.created', category: 'Collaborators', label: 'Collaborator created' },
    { event: 'collaborator.updated', category: 'Collaborators', label: 'Collaborator updated' },
    { event: 'collaborator.approved', category: 'Collaborators', label: 'Collaborator approved (pending → active)' },
    { event: 'collaborator.rejected', category: 'Collaborators', label: 'Collaborator rejected' },
    { event: 'collaborator.deactivated', category: 'Collaborators', label: 'Collaborator deactivated' },
    { event: 'collaborator.deleted', category: 'Collaborators', label: 'Collaborator deleted' },
  ],
  Programs: [
    { event: 'program.created', category: 'Programs', label: 'Program created' },
    { event: 'program.updated', category: 'Programs', label: 'Program updated' },
    { event: 'program.activated', category: 'Programs', label: 'Program activated' },
    { event: 'program.deactivated', category: 'Programs', label: 'Program deactivated' },
    { event: 'program.deleted', category: 'Programs', label: 'Program deleted' },
  ],
  'Program Groups': [
    { event: 'program_group.created', category: 'Program Groups', label: 'Program group created' },
    { event: 'program_group.updated', category: 'Program Groups', label: 'Program group updated' },
    { event: 'program_group.deleted', category: 'Program Groups', label: 'Program group deleted' },
  ],
  Conversions: [
    { event: 'conversion.created', category: 'Conversions', label: 'Conversion created' },
    { event: 'conversion.approved', category: 'Conversions', label: 'Conversion approved' },
    { event: 'conversion.rejected', category: 'Conversions', label: 'Conversion rejected' },
  ],
  Engagements: [
    { event: 'engagement.created', category: 'Engagements', label: 'Engagement created' },
  ],
  Obligations: [
    { event: 'obligation.created', category: 'Obligations', label: 'Obligation created' },
    { event: 'obligation.fulfilled', category: 'Obligations', label: 'Obligation fulfilled' },
    { event: 'obligation.cancelled', category: 'Obligations', label: 'Obligation cancelled' },
  ],
  Fulfillments: [
    { event: 'fulfillment.created', category: 'Fulfillments', label: 'Fulfillment created' },
    { event: 'fulfillment.processing', category: 'Fulfillments', label: 'Fulfillment processing started' },
    { event: 'fulfillment.completed', category: 'Fulfillments', label: 'Fulfillment completed' },
    { event: 'fulfillment.failed', category: 'Fulfillments', label: 'Fulfillment failed' },
  ],
  Payouts: [
    { event: 'payout.created', category: 'Payouts', label: 'Payout created' },
    { event: 'payout.paid', category: 'Payouts', label: 'Payout marked as paid' },
  ],
  Distributors: [
    { event: 'distributor.created', category: 'Distributors', label: 'Distributor created' },
    { event: 'distributor.updated', category: 'Distributors', label: 'Distributor updated' },
    { event: 'distributor.activated', category: 'Distributors', label: 'Distributor activated' },
    { event: 'distributor.deactivated', category: 'Distributors', label: 'Distributor deactivated' },
    { event: 'distributor.deleted', category: 'Distributors', label: 'Distributor deleted' },
  ],
}

/** Flat set of all valid webhook event strings, for validation. */
export const ALL_WEBHOOK_EVENTS: Set<string> = new Set(
  Object.values(WEBHOOK_EVENT_CATEGORIES).flatMap(defs => defs.map(d => d.event))
)
