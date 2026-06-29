/**
 * Recipe add-on (enhancement) patch logic.
 *
 * SHARED LOGIC — canonical source is the website's
 * `siren-website-headless/src/lib/siren-tiers.ts`. This is the framework-free
 * subset the recipe browser needs to turn "base recipe + selected add-ons" into
 * the final apply payload, the same transform the website's "Use this recipe"
 * modal runs. It must stay byte-for-byte equivalent to the website's logic;
 * `enhancements.parity.test.ts` guards that against drift. When the website
 * publishes the shared module, replace this file's body with an import.
 *
 * The patch is real logic, not data: each case reads the base payload (e.g.
 * cascade derives its trigger/units from the first program), so it can't be
 * shipped as a static JSON fragment.
 */

/** Add-on keys the catalog can offer. */
export type EnhancementKey =
  | 'creditAutofulfiller'
  | 'autofulfiller'
  | 'ownedCustomers'
  | 'collaboratorGroup'
  | 'cascade'
  | 'brandedPortal'

/** A field a consumer renders to customize an add-on once it is toggled on. */
export interface EnhancementField {
  /** Dot path into the payload AFTER the add-on's patch is applied. */
  path: string
  label: string
  type: 'number' | 'string'
  default: string | number
  min?: number
  max?: number
  suffix?: string
  /** Multiply the entered value before writing (e.g. dollars -> cents). */
  multiplier?: number
  description?: string
}

interface RecipeProgram {
  name?: string
  units?: string
  incentiveType?: string
  incentiveResolverType?: string
  incentiveArgs?: Record<string, unknown>
  engagementTypes?: { type: string; value?: number; calculationType?: string; args?: Record<string, unknown> }[]
  transactionCompilers?: string[]
  status?: string
  description?: string
}

interface RecipePayload {
  programs?: Record<string, RecipeProgram>
  distributors?: Record<string, unknown>
  currencies?: Record<string, { code?: string }>
  autofulfillers?: Record<string, unknown>
  collaboratorGroups?: Record<string, unknown>
  [key: string]: unknown
}

/**
 * Whether an enhancement can be grafted into this recipe's payload as a toggle.
 * brandedPortal and the Stripe cash autofulfiller are site/install settings with
 * no recipe-schema representation, so they are never toggleable.
 */
export function isEnhancementApplicable(recipe: RecipePayload, key: EnhancementKey): boolean {
  const hasPrograms = !!recipe.programs && Object.keys(recipe.programs).length > 0
  const hasDistributors = !!recipe.distributors && Object.keys(recipe.distributors).length > 0
  switch (key) {
    case 'creditAutofulfiller':
      return !!recipe.currencies && Object.keys(recipe.currencies).length > 0
    case 'ownedCustomers':
      return hasPrograms
    case 'collaboratorGroup':
      return hasPrograms || hasDistributors
    case 'cascade':
      return hasPrograms
    default:
      return false
  }
}

function clonePayload<T>(recipe: T): T {
  return JSON.parse(JSON.stringify(recipe)) as T
}

/**
 * Return a copy of the recipe with the enhancement's configuration grafted in.
 * Each patch adds exactly the features the tier detector keys on, so the
 * effective tier of the patched payload reflects the toggle automatically. A
 * non-applicable key is a no-op.
 */
export function applyEnhancementPatch<T extends RecipePayload>(recipe: T, key: EnhancementKey): T {
  if (!isEnhancementApplicable(recipe, key)) return recipe
  const r = clonePayload(recipe)

  if (key === 'creditAutofulfiller') {
    const curKey = Object.keys(r.currencies ?? {})[0]
    const cur = (r.currencies ?? {})[curKey] as { code?: string } | undefined
    const code = cur?.code ?? curKey.toUpperCase()
    r.autofulfillers = {
      ...(r.autofulfillers ?? {}),
      [`${curKey}Auto`]: { currency: code, method: 'credit' },
    }
    return r
  }

  if (key === 'ownedCustomers') {
    for (const p of Object.values(r.programs ?? {})) {
      const prog = p as RecipeProgram
      const types = prog.engagementTypes ?? []
      if (!types.some((e) => e.type === 'opportunityBoundToCollaborator')) {
        prog.engagementTypes = [...types, { type: 'opportunityBoundToCollaborator', value: 100 }]
      }
    }
    return r
  }

  if (key === 'collaboratorGroup') {
    const programKeys = Object.keys(r.programs ?? {})
    r.collaboratorGroups = {
      ...(r.collaboratorGroups ?? {}),
      reusableRoster: {
        name: 'Reusable Roster',
        description:
          'A reusable set of collaborators bound to this program, so you manage who is eligible from one roster instead of enrolling people one at a time.',
        structure: 'flat',
        programKeys,
      },
    }
    return r
  }

  if (key === 'cascade') {
    const programKeys = Object.keys(r.programs ?? {})
    const baseKey = programKeys[0]
    const base = (r.programs ?? {})[baseKey] as RecipeProgram
    const trigger = base.engagementTypes?.find((e) => e.type)?.type ?? 'referredSiteVisit'
    const units = base.units ?? 'USD'
    const overrideKey = 'uplineOverride'
    r.programs = {
      ...(r.programs ?? {}),
      [overrideKey]: {
        name: 'Upline Override Pool',
        description:
          'Pays the collaborators above the seller a share of an override pool, weighted by their position in the chain. The seller is never credited by this override.',
        incentiveType: 'saleFixedPerTransaction',
        incentiveResolverType: 'performanceSharedPool',
        units,
        status: 'active',
        incentiveArgs: { payoutPerTransaction: 1000 },
        engagementTypes: [
          {
            type: trigger,
            calculationType: 'upline',
            args: { pointsAtLayer1: 100, pointsAtLayer2: 50, pointsAtLayer3: 25, pointsAtLayer4: 0, pointsAtLayer5: 0 },
          },
        ],
        transactionCompilers: ['includeLineItems'],
      },
    }
    r.collaboratorGroups = {
      ...(r.collaboratorGroups ?? {}),
      reportingLine: {
        name: 'Reporting Line',
        description:
          'Orders collaborators from the top of the chain down. A member position decides how the override cascades up the line. Arrange your chain members after installing.',
        structure: 'linearChain',
        programKeys: [...programKeys, overrideKey],
      },
    }
    return r
  }

  return r
}
