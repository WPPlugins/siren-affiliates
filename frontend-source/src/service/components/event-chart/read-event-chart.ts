import { programsApi } from '@service/api/programs'
import { distributorsApi } from '@service/api/distributors'
import { programGroupsApi } from '@service/api/program-groups'
import { registriesApi } from '@service/api/registries'
import { ApiRequestError } from '@service/api/client'
import type { ApiListResponse } from '@core/types/api'
import type { Program } from '@core/types/program'
import type { EventChartDistributor, EventChartEvent, EventChartFocus, EventChartGroup, EventChartProgram, EventChartReward, EventGraphInput } from './event-graph'

/** How many programs and distributors the chart reads for each event. */
export const PER_EVENT = 100

/** A trigger as a program or distributor reports it. */
interface TriggerRow {
  type: string
  calculationType?: string
  calculationArgs?: Record<string, unknown>
}

/** What a screen already holds about its record. */
export type EventChartSubject =
  | { kind: 'program'; program: Pick<Program, 'id' | 'name' | 'status' | 'collaboratorCount' | 'engagementTypes' | 'incentiveType' | 'incentiveCalculation' | 'incentiveConfig' | 'units'> & { collaboratorGroupId?: number | null } }
  | { kind: 'distributor'; distributor: { id: number; name: string; status: string; collaboratorCount?: number | null; engagementTypes?: TriggerRow[] | null } }
  | { kind: 'group'; group: { id: number; name: string; sorter: string; programIds?: number[] } }
  | { kind: 'event'; type: string }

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

/** The event's name from whichever registry knows it, and its id in words when neither does. A registry that fails only costs the names. */
async function eventNames(access: EventChartAccess): Promise<Map<string, string>> {
  const reads = [registriesApi.engagementTypes(), ...(import.meta.env.FEATURE_DISTRIBUTORS && access.distributors ? [registriesApi.metricTypes()] : [])]
  const results = await Promise.allSettled(reads)
  const names = new Map<string, string>()

  results.forEach((result) => {
    if (result.status !== 'fulfilled') return
    ;(result.value.options ?? []).forEach((option) => {
      if (!names.has(option.id)) names.set(option.id, option.name)
    })
  })

  return names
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
  }
}

/**
 * Reads what the chart draws: which events the record uses, then what else uses
 * each event. Programs come from the list's `engagementType` filter and distributors
 * from its `metricType` filter, so a match can't fall past a page. Program groups and
 * distributors are left out of the editions that don't ship them.
 *
 * A failed read rejects. A site that reads its programs from Siren Cloud can't answer
 * which programs use an event, and lands there.
 */
export async function readEventChart(subject: EventChartSubject, access: EventChartAccess = { distributors: true, programGroups: true }): Promise<EventChartData> {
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
  } else {
    types.push(subject.type)
  }

  const eventTypes = [...new Set(types)]
  const distributors = new Map<number, EventChartDistributor>()

  if (subject.kind === 'distributor') {
    // The record itself, however its plan stands.
    const { id, name, status, collaboratorCount } = subject.distributor
    distributors.set(id, { id, name, status, collaboratorCount, events: eventTypes })
  }

  const [names] = await Promise.all([
    eventNames(access),
    ...eventTypes.map(async (type) => {
      const list = await programsApi.list({ engagementType: type, number: PER_EVENT, status: 'active,inactive,draft', fields: LIST_FIELDS })
      if (list.total > list.items.length) capped = true

      list.items.forEach((row) => {
        const known = programs.get(row.id)
        if (known) {
          if (!known.events.includes(type)) known.events.push(type)
          return
        }
        programs.set(row.id, toProgram(row as ProgramRow, [type]))
      })
    }),
    ...(import.meta.env.FEATURE_DISTRIBUTORS && access.distributors
      ? eventTypes.map(async (type) => {
          const list = await ifAllowed(distributorsApi.list({ metricType: type, number: PER_EVENT, status: 'active' }))
          if (list.total > list.items.length) capped = true

          list.items.forEach((row) => {
            const known = distributors.get(row.id)
            if (known) {
              if (!known.events.includes(type)) known.events.push(type)
              return
            }
            distributors.set(row.id, { id: row.id, name: row.name, status: row.status, collaboratorCount: row.collaboratorCount, events: [type] })
          })
        })
      : []),
  ])

  let groups: EventChartGroup[] = []
  if (import.meta.env.FEATURE_PROGRAM_GROUPS && access.programGroups) {
    const list = await ifAllowed(programGroupsApi.list({ number: PER_EVENT }))
    groups = list.items.map((group) => ({ id: group.id, name: group.name, sorter: group.sorter, programIds: group.programIds ?? [] }))

    // A group past the page, on a group's own screen, is still the record.
    if (subject.kind === 'group' && !groups.some((group) => group.id === subject.group.id)) {
      groups.push({ id: subject.group.id, name: subject.group.name, sorter: subject.group.sorter, programIds: subject.group.programIds ?? [] })
    }
  }

  const events: EventChartEvent[] = eventTypes.map((type) => {
    const row = rows.find((candidate) => candidate.type === type)
    const value = row?.calculationType === 'fixed' ? row.calculationArgs?.value : undefined
    return { type, name: names.get(type) ?? eventNameFromId(type), points: typeof value === 'number' ? value : null }
  })

  return { events, programs: [...programs.values()], distributors: [...distributors.values()], groups, focus: focusOf(subject), capped }
}
