/**
 * Feature flags injected at build time.
 *
 * These determine what capabilities the current build supports.
 * The app code should only check these flags, never tier names.
 *
 * @example
 * if (supports.distributors) {
 *   // render distributors screen
 * }
 */
export const supports = {
  /** Core tracking features */
  programs: import.meta.env.FEATURE_PROGRAMS as boolean,
  collaborators: import.meta.env.FEATURE_COLLABORATORS as boolean,
  conversions: import.meta.env.FEATURE_CONVERSIONS as boolean,
  engagements: import.meta.env.FEATURE_ENGAGEMENTS as boolean,
  opportunities: import.meta.env.FEATURE_OPPORTUNITIES as boolean,

  /** Reward management */
  obligations: import.meta.env.FEATURE_OBLIGATIONS as boolean,
  fulfillments: import.meta.env.FEATURE_FULFILLMENTS as boolean,
  transactions: import.meta.env.FEATURE_TRANSACTIONS as boolean,

  /** Program configuration (Essentials tier) */
  programGroups: import.meta.env.FEATURE_PROGRAM_GROUPS as boolean,
  distributors: import.meta.env.FEATURE_DISTRIBUTORS as boolean,

  /** Currency & fulfillment automation (Essentials tier) */
  customCurrencies: import.meta.env.FEATURE_CUSTOM_CURRENCIES as boolean,
  autofulfillers: import.meta.env.FEATURE_AUTOFULFILLERS as boolean,
  /** Store credit balances and adjustments (Essentials tier) */
  storeCredit: import.meta.env.FEATURE_STORE_CREDIT as boolean,

  /** Plus tier */
  collaboratorGroups: import.meta.env.FEATURE_COLLABORATOR_GROUPS as boolean,
  /** Collaborator-owned customers / lifetime attribution (Plus tier) */
  customerOwnership: import.meta.env.FEATURE_CUSTOMER_OWNERSHIP as boolean,
  /** The Plus upgrade prompt where the customer link controls would be (every edition but Lite) */
  customerOwnershipPrompt: import.meta.env.FEATURE_CUSTOMER_OWNERSHIP_PROMPT as boolean,
  /** Stripe Connect Express payouts (Plus tier) */
  stripeConnect: import.meta.env.FEATURE_STRIPE_CONNECT as boolean,
  /** PayPal payouts (Plus tier) */
  paypalPayouts: import.meta.env.FEATURE_PAYPAL_PAYOUTS as boolean,
  /** Customer filters on programs and distributors (Plus tier) */
  customerFilters: import.meta.env.FEATURE_CUSTOMER_FILTERS as boolean,
  /** The Plus upgrade prompt where customer filters would be (every edition but Lite) */
  customerFiltersPrompt: import.meta.env.FEATURE_CUSTOMER_FILTERS_PROMPT as boolean,

  /** Sending events from a merchant's own code, on Pro and Siren Cloud */
  eventIngestion: import.meta.env.FEATURE_EVENT_INGESTION as boolean,

  /** The rules that add people to programs, distributors and groups when something happens to them (Plus, Pro and Siren Cloud) */
  enrollers: import.meta.env.FEATURE_ENROLLERS as boolean,

  /** A link to the pricing page on an event a higher edition holds. The free plugin has none. */
  eventUpgradePrompt: import.meta.env.FEATURE_EVENT_UPGRADE_PROMPT as boolean,

  /** The plan upgrade notice on a recipe refused for its plan. The free plugin names the plan in words. */
  recipeUpgradePrompt: import.meta.env.FEATURE_RECIPE_UPGRADE_PROMPT as boolean,

  /** The Siren Cloud connector's move to Siren Cloud, run as one job (connector only) */
  moveToCloud: import.meta.env.FEATURE_MOVE_TO_CLOUD as boolean,

  /** Condition sets: named lists of conditions people match, for triggers and the Plus features that act on them (Plus tier) */
  conditionSets: import.meta.env.FEATURE_CONDITION_SETS as boolean,
} as const

export type Feature = keyof typeof supports

/**
 * Check if a feature is supported in the current build.
 */
export function isSupported(feature: Feature): boolean {
  return supports[feature] === true
}
