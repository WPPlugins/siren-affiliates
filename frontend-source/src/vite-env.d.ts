/// <reference types="vite/client" />

interface ImportMetaEnv {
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

  /** Plus tier */
  readonly FEATURE_COLLABORATOR_GROUPS: boolean

  /** Collaborator-owned customers / lifetime attribution (Plus tier) */
  readonly FEATURE_CUSTOMER_OWNERSHIP: boolean

  /** Licensed tiers (essentials/pro): render the License tab */
  readonly FEATURE_LICENSING: boolean
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
