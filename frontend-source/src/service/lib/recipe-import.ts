/**
 * Recipe import — pure JS translation of a recipe blueprint (the `payload`
 * a recipe carries, a.k.a. a Siren "recipe JSON") into concrete Siren
 * entities.
 *
 * On a real install this work is done by a PHP background task that walks the
 * blueprint and creates programs, groups, distributors, and collaborators
 * through the domain layer. The demo has no PHP, and any consumer that wants
 * to stand up a Siren instance from a recipe (e.g. spinning a demo up from the
 * marketing site) needs the same translation. This module is that translation,
 * done once, in TypeScript:
 *
 *   - engagement/metric types are upgraded from the blueprint's legacy
 *     `{ type, value }` shape to the current `calculationType` /
 *     `calculationArgs` shape the schemas require;
 *   - `incentiveArgs` is mapped onto a program's `incentiveConfig`;
 *   - program groups are linked to the programs they list.
 *
 * The function is pure: it allocates ids from the supplied context and returns
 * the new entities plus a `created` summary. Callers insert the entities into
 * whatever store they own (the demo pushes them into its in-memory arrays).
 *
 * @see \Siren\Recipes — the server-side importer this mirrors.
 */

import type { Program, ProgramStatus } from '@core/types/program'
import type { Distributor, DistributorStatus } from '@core/types/distributor'
import type { ProgramGroup, ProgramGroupSorter } from '@core/types/program-group'
import type { Collaborator, CollaboratorStatus } from '@core/types/collaborator'

/** A recipe blueprint. Loosely typed — it comes from JSON. */
export type RecipeBlueprint = Record<string, unknown>

interface IdRecord {
  id: number
}

/** Existing entities, used only to allocate non-colliding ids. */
export interface RecipeImportContext {
  programs?: IdRecord[]
  programGroups?: IdRecord[]
  distributors?: IdRecord[]
  collaborators?: IdRecord[]
}

export interface CreatedEntity {
  key: string
  id: number
  name: string
}

export interface RecipeImportResult {
  programs: Program[]
  programGroups: ProgramGroup[]
  distributors: Distributor[]
  collaborators: Collaborator[]
  /** Per-stanza summary keyed by the blueprint key, with the assigned id. */
  created: {
    programs: CreatedEntity[]
    programGroups: CreatedEntity[]
    distributors: CreatedEntity[]
    collaborators: CreatedEntity[]
  }
}

type BlueprintEngagementType = {
  type: string
  value?: number
  calculationType?: string
  // The recipe schema's engagementListener carries calc args under `args`;
  // older/demo blueprints used `calculationArgs`. Accept either.
  args?: Record<string, unknown>
  calculationArgs?: Record<string, unknown>
}

type EngagementTypeRow = {
  id: number
  type: string
  calculationType: string
  calculationArgs: Record<string, unknown>
}

function nextIdFactory(existing: IdRecord[] | undefined): () => number {
  let n = (existing ?? []).reduce((max, x) => Math.max(max, x.id ?? 0), 0)
  return () => ++n
}

function asRecord(value: unknown): Record<string, Record<string, unknown>> | null {
  return value && typeof value === 'object' ? (value as Record<string, Record<string, unknown>>) : null
}

/**
 * Conversion types a program credits, inferred from its incentive type. The
 * blueprint doesn't carry these, but the program builder expects them.
 */
function activeConversionTypesFor(incentiveType: string): string[] {
  if (/lead/i.test(incentiveType)) return ['lead']
  return ['sale']
}

/** Map a blueprint program's `incentiveArgs` onto an `incentiveConfig`. */
function toIncentiveConfig(def: Record<string, unknown>): Record<string, unknown> {
  const args = (def.incentiveArgs as Record<string, unknown> | undefined) ?? {}
  return {
    // incentiveArgs already uses incentiveConfig field names
    // (transactionPercent / payoutPerTransaction / payoutPerProduct /
    // payoutPerLead), so it maps straight across.
    ...args,
    autoApprove: (args.autoApprove as boolean | undefined) ?? false,
    activeConversionTypes:
      (args.activeConversionTypes as string[] | undefined) ??
      activeConversionTypesFor(String(def.incentiveType ?? '')),
  }
}

/**
 * Import a recipe blueprint into concrete entities. Pure: allocates ids from
 * `ctx` and returns the new entities; the caller persists them.
 */
export function importRecipeBlueprint(
  recipe: RecipeBlueprint,
  ctx: RecipeImportContext = {},
): RecipeImportResult {
  const nextProgramId = nextIdFactory(ctx.programs)
  const nextGroupId = nextIdFactory(ctx.programGroups)
  const nextDistributorId = nextIdFactory(ctx.distributors)
  const nextCollaboratorId = nextIdFactory(ctx.collaborators)
  // Engagement/metric type rows need ids that won't collide with seeded ones.
  let engagementTypeId = 9000

  const convertEngagementTypes = (list: unknown): EngagementTypeRow[] => {
    if (!Array.isArray(list)) return []
    return (list as BlueprintEngagementType[]).map((et) => ({
      id: engagementTypeId++,
      type: et.type,
      calculationType: et.calculationType ?? 'fixed',
      calculationArgs: et.calculationArgs ?? et.args ?? { value: et.value ?? 0 },
    }))
  }

  const result: RecipeImportResult = {
    programs: [],
    programGroups: [],
    distributors: [],
    collaborators: [],
    created: { programs: [], programGroups: [], distributors: [], collaborators: [] },
  }

  // Program groups first, so programs can link back to them.
  const groups = asRecord(recipe.programGroups)
  const groupIdByKey: Record<string, number> = {}
  if (groups) {
    for (const [key, def] of Object.entries(groups)) {
      const id = nextGroupId()
      groupIdByKey[key] = id
      const name = (def.name as string) ?? key
      result.programGroups.push({
        id,
        name,
        description: (def.description as string) ?? '',
        sorter: ((def.sorter as string) ?? 'oldestBindingWins') as ProgramGroupSorter,
        programIds: [],
      } as ProgramGroup)
      result.created.programGroups.push({ key, id, name })
    }
  }

  // Programs.
  const programs = asRecord(recipe.programs)
  const programIdByKey: Record<string, number> = {}
  if (programs) {
    for (const [key, def] of Object.entries(programs)) {
      const id = nextProgramId()
      programIdByKey[key] = id
      const name = (def.name as string) ?? key
      result.programs.push({
        id,
        name,
        description: (def.description as string) ?? '',
        status: ((def.status as string) ?? 'active') as ProgramStatus,
        incentiveType: (def.incentiveType as string) ?? '',
        incentiveResolverType: (def.incentiveResolverType as string) ?? 'newestBindingWins',
        units: (def.units as string) ?? 'USD',
        collaboratorCount: 0,
        engagementsCount: 0,
        engagementTypes: convertEngagementTypes(def.engagementTypes),
        transactionCompilers: (def.transactionCompilers as string[]) ?? [],
        incentiveConfig: toIncentiveConfig(def),
      } as Program)
      result.created.programs.push({ key, id, name })
    }
  }

  // Link programs to their group.
  if (groups) {
    for (const [key, def] of Object.entries(groups)) {
      const programKeys = def.programs
      if (!Array.isArray(programKeys)) continue
      const groupId = groupIdByKey[key]
      const group = result.programGroups.find((g) => g.id === groupId)
      if (!group) continue
      for (const pk of programKeys as string[]) {
        const pid = programIdByKey[pk]
        if (!pid) continue
        group.programIds = [...(group.programIds ?? []), pid]
        const prog = result.programs.find((p) => p.id === pid)
        if (prog) prog.programGroupId = groupId
      }
    }
  }

  // Distributors.
  const distributors = asRecord(recipe.distributors)
  if (distributors) {
    for (const [key, def] of Object.entries(distributors)) {
      const id = nextDistributorId()
      const name = (def.name as string) ?? key
      result.distributors.push({
        id,
        name,
        description: (def.description as string) ?? '',
        distributionResolver: (def.distributionResolver as string) ?? 'evenlySharedPool',
        distributionPoolResolver:
          (def.distributionPoolResolver as string) ??
          (def.distributionResolver as string) ??
          'evenlySharedPool',
        status: ((def.status as string) ?? 'active') as DistributorStatus,
        units: (def.units as string) ?? 'USD',
        schedule: Array.isArray(def.schedule) ? (def.schedule as string[]) : null,
        engagementTypes: convertEngagementTypes(def.engagementTypes),
        transactionCompilers: (def.transactionCompilers as string[]) ?? [],
        collaboratorCount: 0,
      } as Distributor)
      result.created.distributors.push({ key, id, name })
    }
  }

  // Collaborators.
  const collaborators = asRecord(recipe.collaborators)
  if (collaborators) {
    for (const [key, def] of Object.entries(collaborators)) {
      const id = nextCollaboratorId()
      const fullName =
        ((def.fullName as string) ?? '').trim() ||
        `${(def.firstName as string) ?? ''} ${(def.lastName as string) ?? ''}`.trim() ||
        (def.email as string) ||
        key
      result.collaborators.push({
        id,
        email: (def.email as string) ?? `${key}@example.com`,
        fullName,
        status: ((def.status as string) ?? 'active') as CollaboratorStatus,
        programs: [],
        aliases: [],
        engagementsCount: 0,
      } as Collaborator)
      result.created.collaborators.push({ key, id, name: fullName })
    }
  }

  return result
}

// ---------------------------------------------------------------------------
// Export — the inverse of importRecipeBlueprint.
// ---------------------------------------------------------------------------

/** The live entities to serialize into a blueprint. */
export interface BlueprintExportState {
  programs?: Program[]
  programGroups?: ProgramGroup[]
  distributors?: Distributor[]
  collaborators?: Collaborator[]
}

export interface BlueprintExportMeta {
  name?: string
  description?: string
}

const INCENTIVE_ARG_KEYS = [
  'transactionPercent',
  'payoutPerTransaction',
  'payoutPerProduct',
  'payoutPerLead',
  'leadRequalificationDays',
] as const

/** A URL/key-safe slug, uniquified against an in-use set. */
function uniqueKey(base: string, used: Set<string>): string {
  const slug =
    base
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '') || 'item'
  let key = slug
  let n = 2
  while (used.has(key)) key = `${slug}-${n++}`
  used.add(key)
  return key
}

/** The recipe schema constrains entity status to this enum. */
function normalizeStatus(status: unknown): 'active' | 'inactive' {
  return String(status).toLowerCase() === 'inactive' ? 'inactive' : 'active'
}

/** Pull the populated incentive args back out of a program's incentiveConfig. */
function toIncentiveArgs(config: unknown): Record<string, number> | undefined {
  if (!config || typeof config !== 'object') return undefined
  const cfg = config as Record<string, unknown>
  const args: Record<string, number> = {}
  for (const key of INCENTIVE_ARG_KEYS) {
    if (typeof cfg[key] === 'number') args[key] = cfg[key] as number
  }
  return Object.keys(args).length ? args : undefined
}

/**
 * Serialize engagement types to the schema's `engagementListener` shape:
 * `{ type, value?, calculationType?, args? }`. `value` is the integer score
 * weight for the `fixed` strategy; richer strategies carry `calculationType`
 * plus an `args` object (NOT `calculationArgs` — that key is rejected by the
 * recipe schema).
 */
function exportEngagementTypes(list: unknown): Array<Record<string, unknown>> | undefined {
  if (!Array.isArray(list) || list.length === 0) return undefined
  return (list as EngagementTypeRow[]).map((et) => {
    const listener: Record<string, unknown> = { type: et.type }
    const args = (et.calculationArgs ?? {}) as Record<string, unknown>
    const value = args.value
    if (typeof value === 'number' && Number.isFinite(value)) {
      listener.value = Math.round(value)
    }
    if (et.calculationType && et.calculationType !== 'fixed') {
      listener.calculationType = et.calculationType
      const rest = { ...args }
      delete rest.value
      if (Object.keys(rest).length) listener.args = rest
    }
    return listener
  })
}

/**
 * Serialize live Siren entities into a recipe blueprint that validates against
 * lib/Recipes/Core/recipe.schema.json — the same JSON Schema a real Siren
 * install validates `/recipes/apply` against. So a configuration built in the
 * demo can be downloaded and imported into a real install. Only setup is
 * exported (programs, groups, distributors, collaborators); runtime activity is
 * not part of a blueprint.
 *
 * The schema marks several fields required and forbids unknown properties, so
 * required fields are always emitted (with sane defaults) and optional ones are
 * only added when present.
 */
export function exportBlueprint(
  state: BlueprintExportState,
  meta: BlueprintExportMeta = {},
): RecipeBlueprint {
  const usedKeys = new Set<string>()
  const programKeyById = new Map<number, string>()

  const programs: Record<string, unknown> = {}
  for (const program of state.programs ?? []) {
    const key = uniqueKey(program.name || 'program', usedKeys)
    programKeyById.set(program.id, key)
    const entry: Record<string, unknown> = {
      name: program.name || key,
      description: program.description ?? '',
      status: normalizeStatus(program.status),
      incentiveType: program.incentiveType ?? '',
      incentiveResolverType: program.incentiveResolverType || 'newestBindingWins',
      units: program.units || 'USD',
    }
    const incentiveArgs = toIncentiveArgs(program.incentiveConfig)
    if (incentiveArgs) entry.incentiveArgs = incentiveArgs
    const engagementTypes = exportEngagementTypes(program.engagementTypes)
    if (engagementTypes) entry.engagementTypes = engagementTypes
    if (program.transactionCompilers?.length) entry.transactionCompilers = program.transactionCompilers
    programs[key] = entry
  }

  const programGroups: Record<string, unknown> = {}
  for (const group of state.programGroups ?? []) {
    const key = uniqueKey(group.name || 'group', usedKeys)
    programGroups[key] = {
      name: group.name || key,
      description: group.description ?? '',
      sorter: group.sorter || 'oldestBindingWins',
      programs: (group.programIds ?? [])
        .map((id) => programKeyById.get(id))
        .filter((k): k is string => Boolean(k)),
    }
  }

  const distributors: Record<string, unknown> = {}
  for (const distributor of state.distributors ?? []) {
    const key = uniqueKey(distributor.name || 'distributor', usedKeys)
    const entry: Record<string, unknown> = {
      name: distributor.name || key,
      description: distributor.description ?? '',
      status: normalizeStatus(distributor.status),
      units: distributor.units || 'USD',
      distributionResolver: distributor.distributionResolver || 'evenlySharedPool',
      distributionPoolResolver:
        distributor.distributionPoolResolver ||
        distributor.distributionResolver ||
        'evenlySharedPool',
    }
    if (Array.isArray(distributor.schedule) && distributor.schedule.length) {
      entry.schedule = distributor.schedule
    }
    const engagementTypes = exportEngagementTypes(distributor.engagementTypes)
    if (engagementTypes) entry.engagementTypes = engagementTypes
    if (distributor.transactionCompilers?.length) {
      entry.transactionCompilers = distributor.transactionCompilers
    }
    distributors[key] = entry
  }

  const collaborators: Record<string, unknown> = {}
  for (const collaborator of state.collaborators ?? []) {
    const key = uniqueKey(collaborator.email || collaborator.fullName || 'collaborator', usedKeys)
    const entry: Record<string, unknown> = {
      email: collaborator.email || `${key}@example.com`,
      status: collaborator.status || 'active',
    }
    if (collaborator.fullName) entry.fullName = collaborator.fullName
    collaborators[key] = entry
  }

  const blueprint: Record<string, unknown> = {
    version: 1,
    name: meta.name || 'My Siren Setup',
    description: meta.description || 'Exported from the Siren demo.',
  }
  if (Object.keys(programs).length) blueprint.programs = programs
  if (Object.keys(programGroups).length) blueprint.programGroups = programGroups
  if (Object.keys(distributors).length) blueprint.distributors = distributors
  if (Object.keys(collaborators).length) blueprint.collaborators = collaborators
  return blueprint
}
