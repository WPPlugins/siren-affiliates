import { programsApi } from '@service/api/programs'
import { distributorsApi } from '@service/api/distributors'
import { programGroupsApi } from '@service/api/program-groups'
import { registriesApi } from '@service/api/registries'
import { ApiRequestError } from '@service/api/client'
import type { ApiListResponse } from '@core/types/api'
import type { Program } from '@core/types/program'
import type { Distributor, DistributorCondition, DistributorSaleMetricLimit } from '@core/types/distributor'
import { SCORE_TOTAL_POOL_RESOLVER, modifiersToSchedule, resolveDistributorSplit } from '@core/types/distributor-shared'
import { bonusPeriodOf, payoutKindOf, triggerNounOf } from '@service/utils/distributor-bonus-words'
import { awardedSaleFeeds, fedByOf } from './awarded-sale-links'
import type { EventChartDistributor, EventChartEvent, EventChartFocus, EventChartGroup, EventChartProgram, EventChartReward, EventGraphInput } from './event-graph'

/** How many programs and distributors the chart reads for each event. */
export const PER_EVENT = 100

/** A trigger as a program or distributor reports it. */
export interface TriggerRow {
  type: string
  calculationType?: string
  calculationArgs?: Record<string, unknown>
}

/** What a screen already holds about its record. */
export type EventChartSubject =
  | { kind: 'program'; program: Pick<Program, 'id' | 'name' | 'status' | 'collaboratorCount' | 'engagementTypes' | 'incentiveType' | 'incentiveCalculation' | 'incentiveConfig' | 'units'> & { collaboratorGroupId?: number | null } }
  | {
      kind: 'distributor'
      distributor: {
        id: number
        name: string
        status: string
        collaboratorCount?: number | null
        engagementTypes?: TriggerRow[] | null
        distributionPoolResolver?: string | null
        units?: string | null
        conditions?: DistributorCondition[] | null
        /** Each sale metric's program limit, as the single read sends it. Null or absent draws no program into it. */
        saleMetricLimits?: DistributorSaleMetricLimit[] | null
        /** How it splits its pool. */
        distributionResolver?: string | null
        /** Its pool percentage. */
        revenuePercentage?: number | null
        /** Its schedule, as stored modifiers. */
        schedule?: string[] | null
      }
    }
  | { kind: 'group'; group: { id: number; name: string; sorter: string; programIds?: number[] } }
  | { kind: 'event'; type: string }
  | { kind: 'preview'; program: PreviewProgram }

/**
 * An unsaved program, drawn as if it were live beside the saved records. Built
 * by the program editor from what is on screen. See `readEventChart`.
 */
export interface PreviewProgram {
  /** The saved program this preview stands in for, or null for a new one. */
  replacesId: number | null
  name: string
  /** Collaborators picked directly. */
  collaboratorCount: number
  collaboratorGroupId: number | null
  /** The program group it would be in, or null. */
  programGroupId: number | null
  engagementTypes: TriggerRow[]
  incentiveType: string
  incentiveConfig: Program['incentiveConfig']
  units: string
}

/** The id a new program's preview is drawn under. No saved record has it. */
export const PREVIEW_PROGRAM_ID = -1

/** What this site's plan allows the chart to read. An edition without them leaves them out regardless. */
export interface EventChartAccess {
  distributors: boolean
  programGroups: boolean
}

export interface EventChartData extends EventGraphInput {
  /** True when an event had more programs or distributors than the chart reads. */
  capped: boolean
}

/** A name for a type no registry names, such as `courseCompleted` read as "Course completed". */
export function eventNameFromId(type: string): string {
  const words = type.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ').trim().toLowerCase()
  return words === '' ? type : words.charAt(0).toUpperCase() + words.slice(1)
}

const LIST_FIELDS = ['id', 'name', 'status', 'collaboratorCount', 'collaboratorGroupId']
/** A group's programs say what they pay as well, since the chart is about them. */
const MEMBER_FIELDS = [...LIST_FIELDS, 'engagementTypes', 'incentiveType', 'incentiveCalculation', 'units']

/** What a program pays, from its incentive type and settings. */
export function rewardOf(program: Pick<Program, 'incentiveType' | 'incentiveCalculation' | 'incentiveConfig' | 'units'>): EventChartReward | null {
  const config = program.incentiveCalculation ?? program.incentiveConfig
  if (!config) return null

  switch (program.incentiveType) {
    case 'saleTransactionPercentage':
      return config.transactionPercent != null ? { kind: 'percent', percent: Number(config.transactionPercent) } : null
    case 'saleFixedPerTransaction':
      return config.payoutPerTransaction != null ? { kind: 'perSale', amount: Number(config.payoutPerTransaction), units: program.units } : null
    case 'saleFixedPerProduct':
      return config.payoutPerProduct != null ? { kind: 'perProduct', amount: Number(config.payoutPerProduct), units: program.units } : null
    case 'leadFixed':
      return config.payoutPerLead != null ? { kind: 'perLead', amount: Number(config.payoutPerLead), units: program.units } : null
    default:
      return null
  }
}

type ProgramRow = Partial<Program> & { id: number; collaboratorGroupId?: number | null }

function toProgram(row: ProgramRow, events: string[]): EventChartProgram {
  return {
    id: row.id,
    name: row.name ?? '',
    status: row.status ?? 'active',
    enrolled: row.collaboratorCount ?? 0,
    boundToGroup: row.collaboratorGroupId != null,
    events,
    reward: row.incentiveType ? rewardOf(row as Pick<Program, 'incentiveType' | 'incentiveCalculation' | 'incentiveConfig' | 'units'>) : undefined,
  }
}

function triggerTypes(rows: Array<{ type: string }> | null | undefined): string[] {
  return (rows ?? []).map((row) => row.type)
}

/** A distributor read's extra fields: who it pays, which programs' sales feed it, what it earns and pays, and how often. */
const BONUS_FIELDS = ['conditions', 'saleMetricLimits', 'engagementTypes', 'revenuePercentage', 'schedule']

/**
 * What a distributor's card says about how it pays, from its stored settings:
 * its payout kind, split, pool percentage, period, what a count counts, and
 * its metrics. A field the read didn't send is left out.
 */
export function payFactsOf(row: {
  distributionResolver?: string | null
  distributionPoolResolver?: string | null
  revenuePercentage?: number | null
  schedule?: string[] | null
  engagementTypes?: TriggerRow[] | null
}): Pick<EventChartDistributor, 'kind' | 'split' | 'poolPercent' | 'period' | 'triggerNoun' | 'metrics'> {
  const split = resolveDistributorSplit(row)
  const metrics = Array.isArray(row.engagementTypes) ? row.engagementTypes : null
  const percent = row.revenuePercentage == null ? null : Number(row.revenuePercentage)

  return {
    kind: payoutKindOf(row.distributionPoolResolver, split),
    split,
    poolPercent: percent !== null && Number.isFinite(percent) ? percent : null,
    period: bonusPeriodOf(modifiersToSchedule(row.schedule).frequency),
    triggerNoun: metrics ? triggerNounOf(metrics.map((metric) => metric.type)) : null,
    metrics,
  }
}

/**
 * What the registries say: each event's name, from whichever registry knows it,
 * and the metric types that fire on a sale. A registry that fails costs only the
 * names, and with them the sale types, so the chart reads as it did before.
 */
async function readRegistries(distributorsOn: boolean): Promise<{ names: Map<string, string>; saleTypes: Set<string> }> {
  const reads = [registriesApi.engagementTypes(), ...(distributorsOn ? [registriesApi.metricTypes()] : [])]
  const results = await Promise.allSettled(reads)
  const names = new Map<string, string>()
  const saleTypes = new Set<string>()

  results.forEach((result, index) => {
    if (result.status !== 'fulfilled') return
    ;(result.value.options ?? []).forEach((option) => {
      if (!names.has(option.id)) names.set(option.id, option.name)
      if (index === 1 && option.firesOnSale === true) saleTypes.add(option.id)
    })
  })

  return { names, saleTypes }
}

/**
 * Whether a distributor's scores are money, as `DistributorScoreUnit` decides:
 * a pool of the scores always is, and so is one with a calculation that scores
 * money. Unknown when the calculations can't be read.
 */
async function scoresMoneyOf(distributor: { distributionPoolResolver?: string | null; engagementTypes?: TriggerRow[] | null }): Promise<boolean | undefined> {
  if (distributor.distributionPoolResolver === SCORE_TOTAL_POOL_RESOLVER) return true
  const rows = distributor.engagementTypes ?? []
  if (rows.length === 0) return false

  try {
    const options = (await registriesApi.metricCalculations())?.options ?? []
    return rows.some((row) => options.some((option) => option.id === row.calculationType && option.scoresMoney === true))
  } catch {
    return undefined
  }
}

/** A listed distributor as the chart draws it. A list row carries no metrics, so only a pool of the scores says its scores are money. */
function toDistributor(row: Distributor, events: string[]): EventChartDistributor {
  const fedBy = fedByOf(row.saleMetricLimits)

  return {
    id: row.id,
    name: row.name,
    status: row.status,
    collaboratorCount: row.collaboratorCount,
    events,
    ...(row.distributionPoolResolver != null ? { poolSource: row.distributionPoolResolver } : {}),
    ...(row.units != null ? { units: row.units } : {}),
    ...(row.distributionPoolResolver === SCORE_TOTAL_POOL_RESOLVER ? { scoresMoney: true } : {}),
    ...(row.conditions ? { conditions: row.conditions } : {}),
    ...(fedBy ? { fedBy } : {}),
    ...payFactsOf(row),
  }
}

/** A paid read a person can't make only leaves its records off the chart, so it doesn't cost the chart. */
async function ifAllowed<T>(read: Promise<ApiListResponse<T>>): Promise<ApiListResponse<T>> {
  try {
    return await read
  } catch (error) {
    if (error instanceof ApiRequestError && (error.status === 403 || error.status === 404)) return { items: [], total: 0, page: 1, perPage: PER_EVENT, totalPages: 0 }
    throw error
  }
}

function focusOf(subject: EventChartSubject): EventChartFocus {
  switch (subject.kind) {
    case 'program':
      return { kind: 'program', id: subject.program.id }
    case 'distributor':
      return { kind: 'distributor', id: subject.distributor.id }
    case 'group':
      return { kind: 'group', id: subject.group.id }
    case 'event':
      return { kind: 'event', type: subject.type }
    case 'preview':
      return { kind: 'program', id: subject.program.replacesId ?? PREVIEW_PROGRAM_ID }
  }
}

/**
 * Reads what the chart draws: which events the record uses, then what else uses
 * each event. Programs come from the list's `engagementType` filter and distributors
 * from its `metricType` filter, so a match can't fall past a page. Program groups and
 * distributors are left out of the editions that don't ship them.
 *
 * A metric that fires on a sale (`firesOnSale` in the metric type registry) is no
 * event, since programs feed it:
 *
 * - Distributors with such a metric are listed by its type, once per type, and each
 *   distributor read carries its conditions and `fedBy`, from its `saleMetricLimits`.
 * - On a distributor's own screen its sale metrics make no event card. It reads the
 *   programs once, up to PER_EVENT, keeps those its `fedBy` names, and draws them with
 *   their events. Whether its scores are money comes from the calculation registry.
 * - Limits that can't be read leave `fedBy` out, and the distributor's sale metric
 *   stays an event card, as the chart drew it before.
 *
 * A failed read rejects. A site that reads its programs from Siren Cloud can't answer
 * which programs use an event, and lands there.
 *
 * A `preview` subject draws an unsaved program as if it were live:
 *
 * - It is drawn under `replacesId`, or PREVIEW_PROGRAM_ID for a new program,
 *   with status `active` whatever its saved status, `preview: true`, and the
 *   engagement types, reward, enrollment and group binding on screen.
 * - A saved row with the same id never shows and never adds its events to
 *   the preview, so the chart shows the unsaved definition only.
 * - It sits in the program group named by `programGroupId`, added to that
 *   group's `programIds`, and in no other group, whatever the saved groups say.
 * - Programs and distributors are read the same way as for a saved program.
 *   The preview only reads. It never writes, and it needs no new endpoint.
 * - Cascades and line item filters are not drawn.
 */
export async function readEventChart(subject: EventChartSubject, access: EventChartAccess = { distributors: true, programGroups: true }): Promise<EventChartData> {
  const distributorsOn = Boolean(import.meta.env.FEATURE_DISTRIBUTORS && access.distributors)
  const registries = readRegistries(distributorsOn)
  const programs = new Map<number, EventChartProgram>()
  const rows: TriggerRow[] = []
  const types: string[] = []
  let capped = false

  if (subject.kind === 'program') {
    const own = toProgram(subject.program, triggerTypes(subject.program.engagementTypes))
    programs.set(own.id, own)
    types.push(...own.events)
  } else if (subject.kind === 'distributor') {
    rows.push(...(subject.distributor.engagementTypes ?? []))
    types.push(...triggerTypes(rows))
  } else if (subject.kind === 'group') {
    if (import.meta.env.FEATURE_PROGRAM_GROUPS && (subject.group.programIds?.length ?? 0) > 0) {
      const members = await programsApi.list({ programGroupId: subject.group.id, number: PER_EVENT, status: 'active,inactive,draft', fields: MEMBER_FIELDS })
      if (members.total > members.items.length) capped = true
      members.items.forEach((row) => {
        const member = toProgram(row as ProgramRow, triggerTypes(row.engagementTypes))
        programs.set(member.id, member)
        types.push(...member.events)
      })
    }
  } else if (subject.kind === 'preview') {
    const draft = subject.program
    const id = draft.replacesId ?? PREVIEW_PROGRAM_ID
    rows.push(...draft.engagementTypes)
    const own: EventChartProgram = {
      id,
      name: draft.name,
      status: 'active',
      enrolled: draft.collaboratorCount,
      boundToGroup: draft.collaboratorGroupId != null,
      events: triggerTypes(draft.engagementTypes),
      reward: rewardOf({ incentiveType: draft.incentiveType, incentiveConfig: draft.incentiveConfig, units: draft.units } as Pick<Program, 'incentiveType' | 'incentiveCalculation' | 'incentiveConfig' | 'units'>) ?? undefined,
      preview: true,
    }
    programs.set(id, own)
    types.push(...own.events)
  } else {
    types.push(subject.type)
  }

  const distributors = new Map<number, EventChartDistributor>()
  // On a distributor's own screen, which programs' sales feed it, and the programs read to find them.
  const ownFedBy = subject.kind === 'distributor' ? fedByOf(subject.distributor.saleMetricLimits) : null
  let candidates: ProgramRow[] = []

  // Its sale metrics are fed by programs, so they are no event.
  let fedMetrics = new Set<string>()
  if (subject.kind === 'distributor' && ownFedBy) {
    const { saleTypes } = await registries
    fedMetrics = new Set([...saleTypes, ...(subject.distributor.saleMetricLimits ?? []).map((limit) => limit.metricType)])
  }

  const eventTypes = [...new Set(types)].filter((type) => !fedMetrics.has(type))

  if (subject.kind === 'distributor') {
    // The record itself, however its plan stands.
    const { id, name, status, collaboratorCount, distributionPoolResolver, units, conditions } = subject.distributor
    distributors.set(id, {
      id,
      name,
      status,
      collaboratorCount,
      events: eventTypes,
      ...(distributionPoolResolver != null ? { poolSource: distributionPoolResolver } : {}),
      ...(units != null ? { units } : {}),
      ...(conditions ? { conditions } : {}),
      ...(ownFedBy ? { fedBy: ownFedBy } : {}),
      ...payFactsOf({ ...subject.distributor, engagementTypes: subject.distributor.engagementTypes ?? [] }),
    })
  }

  const listDistributors = (metricType: string) =>
    ifAllowed(distributorsApi.list({ metricType, number: PER_EVENT, status: 'active', extraFields: BONUS_FIELDS })).then((list) => {
      if (list.total > list.items.length) capped = true
      return list.items
    })

  const [{ names }, ownScoresMoney] = await Promise.all([
    registries,
    subject.kind === 'distributor' ? scoresMoneyOf(subject.distributor) : Promise.resolve(undefined),
    ...eventTypes.map(async (type) => {
      const list = await programsApi.list({ engagementType: type, number: PER_EVENT, status: 'active,inactive,draft', fields: LIST_FIELDS })
      if (list.total > list.items.length) capped = true

      list.items.forEach((row) => {
        const known = programs.get(row.id)
        if (known) {
          // The saved row a preview stands in for adds nothing.
          if (!known.preview && !known.events.includes(type)) known.events.push(type)
          return
        }
        programs.set(row.id, toProgram(row as ProgramRow, [type]))
      })
    }),
    ...(distributorsOn
      ? eventTypes.map(async (type) => {
          ;(await listDistributors(type)).forEach((row) => {
            const known = distributors.get(row.id)
            if (known) {
              if (!known.events.includes(type)) known.events.push(type)
              return
            }
            distributors.set(row.id, toDistributor(row, [type]))
          })
        })
      : []),
    // Distributors whose sales come from programs, which no event's list finds.
    ...(distributorsOn
      ? [
          registries.then(({ saleTypes }) =>
            Promise.all(
              [...saleTypes].map(async (type) =>
                (await listDistributors(type)).forEach((row) => {
                  if (!distributors.has(row.id)) distributors.set(row.id, toDistributor(row, []))
                }),
              ),
            ),
          ),
        ]
      : []),
    // The programs that may feed the record, judged once the groups are read.
    ...(ownFedBy
      ? [
          programsApi.list({ number: PER_EVENT, status: 'active,inactive,draft', fields: MEMBER_FIELDS }).then((list) => {
            if (list.total > list.items.length) capped = true
            candidates = list.items as ProgramRow[]
          }),
        ]
      : []),
  ])

  if (subject.kind === 'distributor' && ownScoresMoney !== undefined) {
    ;(distributors.get(subject.distributor.id) as EventChartDistributor).scoresMoney = ownScoresMoney
  }

  let groups: EventChartGroup[] = []
  if (import.meta.env.FEATURE_PROGRAM_GROUPS && access.programGroups) {
    const list = await ifAllowed(programGroupsApi.list({ number: PER_EVENT }))
    groups = list.items.map((group) => ({ id: group.id, name: group.name, sorter: group.sorter, programIds: group.programIds ?? [] }))

    // A group past the page, on a group's own screen, is still the record.
    if (subject.kind === 'group' && !groups.some((group) => group.id === subject.group.id)) {
      groups.push({ id: subject.group.id, name: subject.group.name, sorter: subject.group.sorter, programIds: subject.group.programIds ?? [] })
    }
  }

  if (subject.kind === 'preview') {
    const id = subject.program.replacesId ?? PREVIEW_PROGRAM_ID
    const target = subject.program.programGroupId
    groups = groups.map((group) => {
      const others = group.programIds.filter((programId) => programId !== id)
      return { ...group, programIds: group.id === target ? [...others, id] : others }
    })
  }

  // Each program that feeds the record comes with all its events, so the chart can start from them.
  const cardTypes = [...eventTypes]
  if (ownFedBy) {
    candidates.forEach((row) => {
      const feeder = toProgram(row, triggerTypes(row.engagementTypes))
      if (!awardedSaleFeeds({ fedBy: ownFedBy }, feeder, groups)) return
      const known = programs.get(feeder.id)
      programs.set(feeder.id, known ? { ...feeder, events: [...new Set([...known.events, ...feeder.events])] } : feeder)
      feeder.events.forEach((type) => {
        if (!cardTypes.includes(type)) cardTypes.push(type)
      })
    })
  }

  const events: EventChartEvent[] = cardTypes.map((type) => {
    const row = rows.find((candidate) => candidate.type === type)
    const stored = row?.calculationType === 'fixed' ? row.calculationArgs?.value : undefined
    const value = typeof stored === 'number' || (typeof stored === 'string' && stored.trim() !== '') ? Number(stored) : NaN
    // A value of 0, or none, scores what staff enter, so the card says nothing about it.
    return { type, name: names.get(type) ?? eventNameFromId(type), points: Number.isFinite(value) && value !== 0 ? value : null }
  })

  return { events, programs: [...programs.values()], distributors: [...distributors.values()], groups, focus: focusOf(subject), capped }
}
