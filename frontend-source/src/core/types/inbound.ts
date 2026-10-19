/**
 * Which of a source's two connections a request is about.
 *
 * `live` turns deliveries into sales. `test` only checks and records them, so
 * a merchant can try a platform's test mode without creating anything owed.
 */
export type InboundMode = 'live' | 'test'

/**
 * Connection status for an inbound webhook source (Stripe, ...).
 *
 * Returned by GET/PUT /inbound/{sourceSlug}. The raw signing secret is never
 * returned — only a masked preview.
 */
export interface InboundConnectionStatus {
  sourceSlug: string
  configured: boolean
  /** The org's webhook URL to paste into the external platform, or null when never configured. */
  webhookUrl: string | null
  /** Masked preview of the stored signing secret (e.g. "••••abcd"), or null. */
  secretPreview: string | null
  /** Which connection this is. Older servers omit it, which means live. */
  mode?: InboundMode
  /** Whether the source can run a separate test-mode connection. */
  supportsTestMode?: boolean
  /**
   * Settings for the storefront or website script, and the checkout pixel,
   * for sources whose referral visits are recorded in the browser (Shopify,
   * and Stripe through the website tracking script). Live connection only.
   */
  storefront?: InboundStorefrontSettings
}

/** What the storefront script and checkout pixel need to reach Siren. */
export interface InboundStorefrontSettings {
  /** Public URL the storefront script records referral visits at. */
  visitUrl: string
  /** Public URL the checkout pixel claims orders at, or null when the source takes no claims. */
  claimUrl: string | null
  /** Where the script puts the tracking id: a Shopify cart attribute, or Stripe's `client_reference_id`. */
  attribute: string
  /** The query parameter the org's referral links carry the tracking code in. */
  referralParam: string
  /**
   * How many days the script keeps a visit token: the longest expiration among
   * the org's active programs, or 400 when one never expires.
   */
  attributionWindowDays?: number
}

export interface ConfigureInboundInput {
  signingSecret: string
  mode?: InboundMode
}

/** Who a live sale on the delivery's tracking id would have credited. */
export interface InboundTestCredit {
  collaboratorId: number
  collaboratorName: string
  programId: number
  programName: string
}

/**
 * One delivery received on a test-mode connection.
 *
 * Returned by GET /inbound/{sourceSlug}/test-deliveries. It is never a sale:
 * it records what the delivery would have done on the live connection.
 */
export interface InboundTestDelivery {
  id: number
  test: true
  sourceSlug: string
  /** What a live connection would have done, or `refused` when it reached the wrong endpoint. */
  outcome: 'sale' | 'renewal' | 'refund' | 'ignored' | 'refused'
  eventId: string | null
  eventType: string | null
  note: string | null
  /** Order amount in minor units. */
  amount: number | null
  currency: string | null
  externalId: string | null
  customerId: string | null
  trackingId: number | null
  credits: InboundTestCredit[]
  receivedAt: string
}
