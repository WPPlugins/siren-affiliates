/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Public self-serve SaaS signup; enabled only by the deployment build. */
  readonly VITE_SAAS_SIGNUP_ENABLED?: string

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
  readonly FEATURE_STRIPE_CONNECT: boolean
  readonly FEATURE_PAYPAL_PAYOUTS: boolean

  /** Collaborator-owned customers / lifetime attribution (Plus tier) */
  readonly FEATURE_CUSTOMER_OWNERSHIP: boolean

  /** Licensed tiers (essentials/pro): render the License tab */
  readonly FEATURE_LICENSING: boolean

  /** The Siren Cloud connector: the move to Siren Cloud runs as one job */
  readonly FEATURE_MOVE_TO_CLOUD: boolean
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
