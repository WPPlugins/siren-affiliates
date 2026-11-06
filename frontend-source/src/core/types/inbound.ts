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
 * Returned by GET/POST/PUT /inbound/{sourceSlug}. The raw signing secret is
 * never returned — only a masked preview.
 */
export interface InboundConnectionStatus {
  sourceSlug: string
  configured: boolean
  /**
   * Whether the merchant started setting the source up, which is when its
   * webhook URL is made. Reading the status never starts it. Older servers
   * omit it and always return a webhook URL.
   */
  started?: boolean
  /** The org's webhook URL to paste into the external platform, or null before setup starts. */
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
  /**
   * True on a live connection that started before storefront keys existed.
   * Starting setup again makes its key, and then `storefront` is present.
   */
  storefrontPending?: boolean
  /** What reached the connection, for sources that report their deliveries. */
  deliveries?: InboundDeliveries
  /** The store's saved address and handle, for sources whose stores have their own addresses. */
  store?: InboundStore
}

/** One event type a source reads, and when deliveries of it were verified. */
export interface InboundDeliveryTopic {
  /** The platform's name for the event, such as `orders/paid`. */
  topic: string
  /** Whether the connection needs it. Product events only keep names current. */
  required: boolean
  /** ISO time of the first delivery whose signature matched the saved key, or null. */
  firstVerifiedAt: string | null
  lastVerifiedAt: string | null
}

/** Why a delivery was refused: no key saved yet, or a signature that did not match. */
export type InboundRefusalReason = 'no_key' | 'signature'

export interface InboundDeliveries {
  topics: InboundDeliveryTopic[]
  /** The store the earliest verified delivery named, such as `example.myshopify.com`. */
  sender: string | null
  lastVerifiedAt: string | null
  lastRefused: {
    at: string
    topic: string | null
    reason: InboundRefusalReason | null
    /** The store the refused delivery named. Not verified. */
    sender: string | null
  } | null
  /** True when the last refusal came after every verified delivery. */
  refusedSinceVerified: boolean
}

export interface InboundStore {
  /** The address saved on the Property, or null. */
  address: string | null
  /** The platform's handle for the store, when Siren knows it. */
  handle: string | null
}

/** The answer to saving a store's address. */
export interface InboundStoreAddressResult {
  siteUrl: string
  handle: string | null
  /** Whether the store's home page asks for a password. */
  passwordProtected: boolean
  /** Whether Siren could read the home page. */
  checked: boolean
  /** Why the page could not be read, or null. */
  problem: string | null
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
  /**
   * The full URL of Siren's hosted tracker script, token included. Present only
   * for an org admin on Siren Cloud, where Cloud can sign tracker tokens. When
   * it is missing, the screens show the generated snippets.
   */
  trackerScriptUrl?: string
  /** The signed token inside `trackerScriptUrl`. */
  trackerToken?: string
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
 * Returned by GET /inbound/{sourceSlug}/test-deliveries. A sale, renewal or
 * refund is recorded as a test sale, marked Test and never paid, and the row
 * names its transaction. A product or promotion code is saved apart from the
 * live ones.
 */
export interface InboundTestDelivery {
  id: number
  test: true
  sourceSlug: string
  /** What the delivery did, or `refused` when it reached the wrong endpoint. */
  outcome: 'sale' | 'renewal' | 'refund' | 'product' | 'coupon' | 'ignored' | 'refused'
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
  /**
   * Whether the delivery recorded a test sale, renewal or refund, kept or
   * deleted since. False on rows logged before test-mode deliveries were
   * recorded, which only said what a live connection would do.
   */
  recorded?: boolean
  /** The test transaction the delivery recorded, until the test sales are deleted. */
  transactionId?: number | null
  receivedAt: string
}
