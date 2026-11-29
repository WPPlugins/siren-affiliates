/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Public self-serve SaaS signup; enabled only by the deployment build. */
  readonly VITE_SAAS_SIGNUP_ENABLED?: string

  /** Siren Cloud legal pages. Empty uses the page on the public website. */
  readonly VITE_TERMS_URL?: string
  readonly VITE_PRIVACY_URL?: string
  readonly VITE_REFUNDS_URL?: string

  /**
   * The Siren website's origin, for sign-in shared with it. Empty keeps
   * sign-in to the app alone. The server must also have the handoff secret.
   */
  readonly VITE_SIREN_WEBSITE_URL?: string

  /** Core tracking features */
  readonly FEATURE_PROGRAMS: boolean
  readonly FEATURE_COLLABORATORS: boolean
  readonly FEATURE_CONVERSIONS: boolean
  readonly FEATURE_ENGAGEMENTS: boolean
  readonly FEATURE_OPPORTUNITIES: boolean

  /** Reward management */
  readonly FEATURE_OBLIGATIONS: boolean
  readonly FEATURE_FULFILLMENTS: boolean
  readonly FEATURE_TRANSACTIONS: boolean

  /** Program configuration */
  readonly FEATURE_PROGRAM_GROUPS: boolean
  readonly FEATURE_DISTRIBUTORS: boolean
  readonly FEATURE_DISTRIBUTIONS: boolean

  /** Currency, store credit and payout automation (Essentials tier) */
  readonly FEATURE_CUSTOM_CURRENCIES: boolean
  readonly FEATURE_AUTOFULFILLERS: boolean
  readonly FEATURE_STORE_CREDIT: boolean

  /** Plus tier */
  readonly FEATURE_COLLABORATOR_GROUPS: boolean
  readonly FEATURE_CUSTOMER_FILTERS: boolean
  readonly FEATURE_CUSTOMER_FILTERS_PROMPT: boolean
  readonly FEATURE_EVENT_INGESTION: boolean
  readonly FEATURE_EVENT_UPGRADE_PROMPT: boolean
  readonly FEATURE_RECIPE_UPGRADE_PROMPT: boolean
  readonly FEATURE_STRIPE_CONNECT: boolean
  readonly FEATURE_PAYPAL_PAYOUTS: boolean

  /** Collaborator-owned customers / lifetime attribution (Plus tier) */
  readonly FEATURE_CUSTOMER_OWNERSHIP: boolean
  readonly FEATURE_CUSTOMER_OWNERSHIP_PROMPT: boolean

  /** The rules that move people between programs, distributors and groups (Plus and Pro tiers and Siren Cloud) */
  readonly FEATURE_ENROLLERS: boolean

  /** Licensed tiers (essentials/pro): render the License tab */
  readonly FEATURE_LICENSING: boolean

  /** The Siren Cloud connector: the move to Siren Cloud runs as one job */
  readonly FEATURE_MOVE_TO_CLOUD: boolean
  readonly FEATURE_CONDITION_SETS: boolean
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}

/**
 * True only in the sandbox bundle (`npm run build:sandbox`), false in every
 * other. Replaced at build time, so code behind `if (__SIREN_SANDBOX__)` is
 * left out of every other bundle entirely.
 */
declare const __SIREN_SANDBOX__: boolean
