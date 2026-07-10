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

  /** Plus tier */
  collaboratorGroups: import.meta.env.FEATURE_COLLABORATOR_GROUPS as boolean,
  /** Collaborator-owned customers / lifetime attribution (Plus tier) */
  customerOwnership: import.meta.env.FEATURE_CUSTOMER_OWNERSHIP as boolean,
} as const

export type Feature = keyof typeof supports

/**
 * Check if a feature is supported in the current build.
 */
export function isSupported(feature: Feature): boolean {
  return supports[feature] === true
}
