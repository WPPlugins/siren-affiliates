import type { AwardedSaleProgramScope, DistributorCondition, PayoutKind } from '@core/types/distributor'
import type { BonusPeriod, EarnMetric, TriggerNoun } from '@service/utils/distributor-bonus-words'
import { awardedSaleFeeds } from './awarded-sale-links'
import { edgeKey, type FlowEdge, type FlowEdgeKind, type FlowGraphModel, type FlowLane, type FlowNode, type FlowPath } from '@service/components/flow-graph'

/** A trigger event on the chart. A type this build doesn't know still has a name, worked out from its id. */

/** How many lines into one distributor make it gather them on a rail of its own. */
const GATHER_AT = 5
/** How far left of the end card's rail a gathering distributor's rail runs. */
const GATHER_RAIL_OFFSET = 12

export interface EventChartEvent {
  type: string
  name: string
  /** The points one of these adds, when the chart is about a distributor that adds a fixed number. */
  points?: number | null
}

/** What a program pays. Each kind reads as its own sentence. */
export type EventChartReward =
  | { kind: 'percent'; percent: number }
  | { kind: 'perSale' | 'perProduct' | 'perLead'; amount: number; units?: string }

export interface EventChartProgram {
  id: number
  name: string
  status: string
  /** Collaborators enrolled directly. */
  enrolled: number
  /** Whether a collaborator group is bound to it, whose members can earn with no direct enrollment. */
  boundToGroup?: boolean
  /** The trigger events it uses. */
  events: string[]
  reward?: EventChartReward | null
  /** An unsaved program drawn as if live. The chart marks it "Preview" and gives it no record link. */
  preview?: boolean
}

export interface EventChartDistributor {
  id: number
  name: string
  status: string
  collaboratorCount?: number | null
  /**
   * The events that add points to it straight from an event card. A metric
   * that scores the sales programs award is no event, so it stays out of this
   * list and comes in through `fedBy`.
   */
  events: string[]
  /**
   * For an `awardedSale` metric, which programs' sales it counts, as stored:
   * the scope and the two lists. Absent when it has no such metric. The
   * chart draws an edge from each program that feeds it.
   */
  fedBy?: { programScope: AwardedSaleProgramScope; programIds: number[]; programGroupIds: number[] } | null
  /** Where its pool comes from: a revenue id or `scoreTotal`. Shown on the node. */
  poolSource?: string | null
  /** Whether its scores are money, so the node formats them as currency. Unknown leaves amounts out. */
  scoresMoney?: boolean
  /** The currency a money score is in. */
  units?: string | null
  /** Who it pays. Each distributor is its own node, and its conditions sit on a label on the line into it. */
  conditions?: DistributorCondition[]
  /** Whether it pays each person their own score's part (`personal`) or shares a pool (`shared`), as `PayoutKind::of()` decides it. */
  kind?: PayoutKind
  /** The stored split rule (`distributionResolver`). */
  split?: string | null
  /** The stored pool percentage (`revenuePercentage`), of revenue or of the scores. */
  poolPercent?: number | null
  /** The period its counts reset with, from its schedule. */
  period?: BonusPeriod | null
  /** What a trigger count counts, from its metric types. */
  triggerNoun?: TriggerNoun | null
  /** Its metrics, for the words on what it earns. Null when the read gave none. */
  metrics?: EarnMetric[] | null
}

export interface EventChartGroup {
  id: number
  name: string
  sorter: string
  programIds: number[]
}

/** What the chart is about. One event is enough to draw it, as one record is. */
export type EventChartFocus =
  | { kind: 'program'; id: number }
  | { kind: 'distributor'; id: number }
  | { kind: 'group'; id: number }
  | { kind: 'event'; type: string }

export interface EventGraphInput {
  events: EventChartEvent[]
  programs: EventChartProgram[]
  distributors: EventChartDistributor[]
  groups: EventChartGroup[]
  focus: EventChartFocus
}

/** Why a program pays no one, or null when it can pay. */
export type CantPayReason = 'inactive' | 'draft' | 'trashed' | 'no_one_enrolled' | 'no_events'

export type EventNodeData =
  | { type: 'event'; event: EventChartEvent }
  | { type: 'program'; program: EventChartProgram; why: CantPayReason | null; own: boolean; inFocusGroup: boolean }
  | { type: 'distributor'; distributor: EventChartDistributor; own: boolean }
  /** Who a distributor pays, as a label on the line into its card. */
  | { type: 'conditions'; distributor: EventChartDistributor }
  | { type: 'cantPay'; programs: Array<{ program: EventChartProgram; why: CantPayReason }> }
  | { type: 'end'; hasGroups: boolean }

export type EventFlowModel = FlowGraphModel<EventNodeData>

/** The box a group's programs sit in. It connects nothing. Its programs' lines do that. */
export interface EventGraphBox {
  id: string
  group: EventChartGroup
  own: boolean
}

export type EventGraphEmpty = 'group_no_programs' | 'no_events' | 'nothing_uses_event'

export interface EventGraph {
  model: EventFlowModel
  boxes: EventGraphBox[]
  /** What traces on load: a node, or the whole group for a group's screen. */
  current: string | null
  /** The programs of the group on the screen, whose paths trace together. */
  focusPrograms: string[]
  /** Why there is no chart, when there isn't one. */
  empty: EventGraphEmpty | null
  /** Whether a program on the chart sends the sales it awards to a distributor. */
  feeds: boolean
}

export const END_NODE = 'can-pay'
export const CANT_PAY_NODE = 'cant-pay'
const eventId = (type: string) => `event:${type}`
const programId = (id: number) => `program:${id}`
const distributorId = (id: number) => `distributor:${id}`
const conditionsId = (id: number) => `conditions:${id}`

/** Whether a distributor holds a condition the chart can read. A recipe hands its payload over unchecked, so an entry may be no condition at all. */
function hasConditions(distributor: EventChartDistributor): boolean {
  return (distributor.conditions ?? []).some((condition) => condition !== null && typeof condition === 'object' && typeof condition.type === 'string')
}
const boxId = (id: number) => `group:${id}`

/**
 * Why a program can't pay. It earns only while active, and only for a collaborator
 * enrolled directly or through a bound collaborator group.
 */
export function cantPayReason(program: EventChartProgram): CantPayReason | null {
  if (program.status === 'deleted') return 'trashed'
  if (program.status === 'draft') return 'draft'
  if (program.status !== 'active') return 'inactive'
  if (program.events.length === 0) return 'no_events'
  if (program.enrolled <= 0 && !program.boundToGroup) return 'no_one_enrolled'

  return null
}

/** A rule's short form for a box's subtitle, or null for a rule this build doesn't know. */
export function ruleWord(sorter: string): 'newest' | 'oldest' | null {
  if (sorter === 'newestBindingWins') return 'newest'
  if (sorter === 'oldestBindingWins') return 'oldest'
  return null
}

const byName = (a: { name: string }, b: { name: string }) => a.name.localeCompare(b.name)

class Builder {
  nodes = new Map<string, FlowNode<EventNodeData>>()
  edges = new Map<string, FlowEdge>()
  lanes = new Map<string, FlowLane>()

  node(id: string, phase: number, data: EventNodeData, options: { countsWhenLast?: boolean; dashed?: boolean; plain?: boolean } = {}) {
    if (!this.nodes.has(id)) {
      this.nodes.set(id, { id, phase, lanes: [], data, countsWhenLast: options.countsWhenLast ?? false, dashed: options.dashed, ...(options.plain ? { plain: true } : {}) })
    }
  }

  /** One way through the graph, from an event. */
  route(chain: string[], kind: FlowEdgeKind = '') {
    const lane = chain.join('|')
    this.lanes.set(lane, { id: lane })

    chain.forEach((id, index) => {
      this.nodes.get(id)?.lanes.push(lane)
      if (index > 0 && !this.edges.has(edgeKey(chain[index - 1], id))) this.edges.set(edgeKey(chain[index - 1], id), { from: chain[index - 1], to: id, kind: kind })
    })
  }
}

const NO_GRAPH = (empty: EventGraphEmpty): EventGraph => ({ model: { lanes: [], nodes: [], edges: [] }, boxes: [], current: null, focusPrograms: [], empty, feeds: false })

/** Every card a card reaches along a line, whichever way the line runs. */
function reachable(model: EventFlowModel, start: string): Set<string> {
  const neighbours = new Map<string, string[]>(model.nodes.map((node) => [node.id, []]))
  model.edges.forEach((edge) => {
    neighbours.get(edge.from)?.push(edge.to)
    neighbours.get(edge.to)?.push(edge.from)
  })

  const seen = new Set([start])
  const queue = [start]

  while (queue.length > 0) {
    neighbours.get(queue.pop() as string)?.forEach((id) => {
      if (seen.has(id)) return
      seen.add(id)
      queue.push(id)
    })
  }

  return seen
}

/**
 * Whether every card reaches every other along a line. The box a group's programs
 * sit in doesn't count, because it connects nothing.
 */
export function isConnected(model: EventFlowModel): boolean {
  return model.nodes.length === 0 || reachable(model, model.nodes[0].id).size === model.nodes.length
}

/**
 * The lines that reach the end card, one per group and one per program outside a
 * group. In the graph each program keeps its own edge, and a group's edges draw as
 * one line across its box's edge.
 */
export function endLines(model: EventFlowModel): string[] {
  const sources = model.edges.filter((edge) => edge.to === END_NODE).map((edge) => edge.from)
  const boxOf = new Map(model.nodes.map((node) => [node.id, node.block?.box]))

  return [...new Set(sources.map((id) => boxOf.get(id) ?? id))]
}

/**
 * The chart's graph, and nothing about how it looks. Everything on it hangs off an
 * event, and everything that can pay joins at one end card. A group's programs that
 * can't pay send it no line, so when one would otherwise sit on an island, a dotted
 * line joins it to the card above it in the box.
 *
 * A distributor whose awarded sale metric counts a program's sales (see
 * `awardedSaleFeeds`) gets a line from each program on the chart that can pay
 * and feeds it, and sits a column after them, beside the end card. Only the
 * programs whose sales count on the chart draw that line: the record on a
 * program's chart, the group's programs on a group's chart, and the record's
 * feeders on a distributor's chart, whose own card keeps every feeder. An
 * event's chart counts every program. Each distributor is its own card, so
 * each level of a sliding scale shows apart. A distributor with conditions
 * takes its lines through a label directly above its card, in the same
 * column, that says who it pays, and a short stub joins the two.
 */
export function buildEventGraph({ events: given, programs, distributors, groups, focus }: EventGraphInput): EventGraph {
  const groupOf = new Map<number, EventChartGroup>()
  // A program sits in one group, which the table's key guarantees.
  ;[...groups].sort((a, b) => a.id - b.id).forEach((group) => group.programIds.forEach((id) => {
    if (!groupOf.has(id)) groupOf.set(id, group)
  }))

  const focusGroup = focus.kind === 'group' ? groups.find((group) => group.id === focus.id) : undefined
  const members = focusGroup ? programs.filter((program) => focusGroup.programIds.includes(program.id)) : []

  if (focusGroup && focusGroup.programIds.length === 0) return NO_GRAPH('group_no_programs')
  if (given.length === 0) return NO_GRAPH('no_events')

  const canPay = (program: EventChartProgram) => cantPayReason(program) === null
  const givenTypes = new Set(given.map((event) => event.type))
  const ownDistributor = focus.kind === 'distributor' ? distributors.find((distributor) => distributor.id === focus.id) : undefined
  // A distributor's chart holds its own events and those of the programs that can pay and feed it. Any other event would sit on an island.
  const reach = ownDistributor
    ? new Set([
        ...ownDistributor.events,
        ...programs.filter((program) => canPay(program) && awardedSaleFeeds(ownDistributor, program, groups)).flatMap((program) => program.events),
      ])
    : givenTypes
  const events = given.filter((event) => reach.has(event.type))
  const onChart = new Set(events.map((event) => event.type))
  const heardBy = (item: { events: string[] }) => item.events.filter((type) => onChart.has(type))
  const isOwn = (program: EventChartProgram) => focus.kind === 'program' && focus.id === program.id
  const inFocusGroup = (program: EventChartProgram) => members.includes(program)

  const uses = programs.filter((program) => heardBy(program).length > 0 || isOwn(program) || inFocusGroup(program))
  const drawn = uses.filter((program) => canPay(program) || isOwn(program) || inFocusGroup(program))
  const folded = uses.filter((program) => !drawn.includes(program))
  // A program that can't pay awards no sale, so it feeds nothing.
  const feedersOf = (distributor: EventChartDistributor) => drawn.filter((program) => canPay(program) && heardBy(program).length > 0 && awardedSaleFeeds(distributor, program, groups))
  /*
   * The programs whose sales count on this chart. A program's chart counts its
   * own, a group's its members', and a distributor's the programs that feed it,
   * so a bonus two steps from the record stays off. An event's chart counts
   * every program on it.
   */
  const counting: EventChartProgram[] | null =
    focus.kind === 'program' ? drawn.filter(isOwn) : focusGroup ? drawn.filter(inFocusGroup) : ownDistributor ? feedersOf(ownDistributor) : null
  // The record's own distributor keeps every feeder. Any other only those that count here.
  const shownFeedersOf = (distributor: EventChartDistributor) =>
    distributor === ownDistributor || counting === null ? feedersOf(distributor) : feedersOf(distributor).filter((program) => counting.includes(program))
  const shownDistributors = distributors.filter((distributor) => {
    const own = focus.kind === 'distributor' && focus.id === distributor.id
    return own || (distributor.status === 'active' && (heardBy(distributor).length > 0 || shownFeedersOf(distributor).length > 0))
  })
  // Nothing adds to the record when no event does and no program that can pay feeds it.
  if (ownDistributor && heardBy(ownDistributor).length === 0 && feedersOf(ownDistributor).length === 0) return NO_GRAPH('no_events')

  if (focus.kind === 'event' && uses.length === 0 && shownDistributors.length === 0) return NO_GRAPH('nothing_uses_event')

  const builder = new Builder()
  const blockOf = (program: EventChartProgram) => {
    const group = groupOf.get(program.id)
    return group ? drawn.filter((other) => groupOf.get(other.id) === group) : [program]
  }

  // Whatever shares more of the record's events sits nearer the top, so fewer lines cross.
  const blockRank = (program: EventChartProgram): Array<number | string> => {
    const block = blockOf(program)
    const group = groupOf.get(program.id)

    return [
      block.some(isOwn) || block.some(inFocusGroup) ? 0 : 1,
      -new Set(block.flatMap(heardBy)).size,
      group ? 0 : 1,
      group ? group.name : program.name,
      group ? group.id : program.id,
    ]
  }
  const compareRanks = (a: Array<number | string>, b: Array<number | string>) => {
    for (let index = 0; index < a.length; index++) {
      if (a[index] === b[index]) continue
      if (typeof a[index] === 'number' && typeof b[index] === 'number') return (a[index] as number) - (b[index] as number)
      return String(a[index]).localeCompare(String(b[index]))
    }
    return 0
  }
  // In a box the record leads and whatever can pay sits above what can't, so a dotted line only ever spans neighbours.
  const inBlockRank = (program: EventChartProgram) => [isOwn(program) ? 0 : 1, canPay(program) ? 0 : 1, -heardBy(program).length, program.name, program.id]
  const ordered = [...drawn].sort((a, b) => compareRanks(blockRank(a), blockRank(b)) || compareRanks(inBlockRank(a), inBlockRank(b)))
  const firstPaying = ordered.find(canPay)
  const ownNode = focus.kind === 'program' ? programId(focus.id) : focus.kind === 'distributor' ? distributorId(focus.id) : null
  const usesReach = (type: string) => uses.filter((program) => program.events.includes(type)).length + shownDistributors.filter((item) => item.events.includes(type)).length

  ;[...events].sort((a, b) => usesReach(a.type) - usesReach(b.type) || byName(a, b)).forEach((event, index) => {
    builder.node(eventId(event.type), 0, { type: 'event', event })
    const anchors = ownNode ? [ownNode] : focusGroup ? members.filter((member) => member.events.includes(event.type)).map((member) => programId(member.id)) : undefined
    ;(builder.nodes.get(eventId(event.type)) as FlowNode<EventNodeData>).block = { order: index, ...(anchors ? { anchors } : {}) }
  })

  if (firstPaying) {
    const anchorPrograms = focusGroup ? drawn.filter((program) => inFocusGroup(program) && canPay(program)) : ordered.filter((program) => isOwn(program) && canPay(program))
    const anchors = (anchorPrograms.length > 0 ? anchorPrograms : [firstPaying]).map((program) => programId(program.id))
    builder.node(END_NODE, 2, { type: 'end', hasGroups: drawn.some((program) => groupOf.has(program.id)) }, { countsWhenLast: true })
    // On a distributor's chart the end card leads its column, so the record sits right under it.
    ;(builder.nodes.get(END_NODE) as FlowNode<EventNodeData>).block = { order: 0, collects: true, anchors, ...(focus.kind === 'distributor' ? { lead: true } : {}) }
  }

  let order = 1
  const distributorOwn = (distributor: EventChartDistributor) => focus.kind === 'distributor' && focus.id === distributor.id
  const ownDistributors = shownDistributors.filter(distributorOwn)
  const otherDistributors = shownDistributors.filter((distributor) => !distributorOwn(distributor)).sort(byName)
  // A distributor's lines end at its card, through the label saying who it pays when it has conditions.
  const distributorTail = (distributor: EventChartDistributor) => [...(hasConditions(distributor) ? [conditionsId(distributor.id)] : []), distributorId(distributor.id)]
  const placeDistributor = (distributor: EventChartDistributor) => {
    const id = distributorId(distributor.id)
    const own = distributorOwn(distributor)
    const counts = distributor.status === 'active'
    const phase = shownFeedersOf(distributor).length > 0 ? 2 : 1
    // Five or more lines in gather on a rail of their own, left of the end card's, in place of a fan of curves.
    const gathers = shownFeedersOf(distributor).length + heardBy(distributor).length >= GATHER_AT ? { collects: true, railOffset: GATHER_RAIL_OFFSET } : {}
    // The record leads its column, under the end card.
    const lead = own ? { lead: true } : {}
    // The label sits directly above its card, in the same column, and takes the lines in.
    if (hasConditions(distributor)) {
      builder.node(conditionsId(distributor.id), phase, { type: 'conditions', distributor }, { plain: true })
      ;(builder.nodes.get(conditionsId(distributor.id)) as FlowNode<EventNodeData>).block = { order: order++, ...lead, ...gathers }
    }
    builder.node(id, phase, { type: 'distributor', distributor, own }, { countsWhenLast: counts, dashed: own && !counts })
    ;(builder.nodes.get(id) as FlowNode<EventNodeData>).block = { order: order++, ...lead, ...(hasConditions(distributor) ? {} : gathers) }
    heardBy(distributor).forEach((type) => builder.route([eventId(type), ...distributorTail(distributor)], 'points'))
  }

  ownDistributors.forEach(placeDistributor)

  ordered.forEach((program) => {
    const id = programId(program.id)
    const why = cantPayReason(program)
    const group = groupOf.get(program.id)
    builder.node(id, 1, { type: 'program', program, why, own: isOwn(program), inFocusGroup: inFocusGroup(program) }, { dashed: why !== null })
    ;(builder.nodes.get(id) as FlowNode<EventNodeData>).block = { order: order++, ...(group ? { box: boxId(group.id) } : {}) }
    heardBy(program).forEach((type) => builder.route(why === null ? [eventId(type), id, END_NODE] : [eventId(type), id]))
  })

  otherDistributors.forEach(placeDistributor)

  // Each route of a program that feeds a distributor runs on into it, once every card is placed.
  let feeds = false
  shownDistributors.forEach((distributor) =>
    shownFeedersOf(distributor).forEach((program) => {
      feeds = true
      heardBy(program).forEach((type) => builder.route([eventId(type), programId(program.id), ...distributorTail(distributor)], 'points'))
    }),
  )

  if (folded.length > 0) {
    const entries = folded.map((program) => ({ program, why: cantPayReason(program) as CantPayReason }))
    builder.node(CANT_PAY_NODE, 1, { type: 'cantPay', programs: entries }, { dashed: true })
    ;(builder.nodes.get(CANT_PAY_NODE) as FlowNode<EventNodeData>).block = { order: order++ }
    events.filter((event) => folded.some((program) => program.events.includes(event.type))).forEach((event) => builder.route([eventId(event.type), CANT_PAY_NODE]))
  }

  const model: EventFlowModel = { lanes: [...builder.lanes.values()], nodes: [...builder.nodes.values()], edges: [...builder.edges.values()] }
  // A label joins its card by a short line down the column.
  model.edges.forEach((edge) => {
    if (edge.from.startsWith('conditions:')) edge.stub = true
  })

  // A group's program that can't pay can sit on an island, since it sends the end card no line. Each one joins the card above it.
  if (focusGroup && !isConnected(model)) {
    const box = ordered.filter(inFocusGroup)
    box.slice(1).forEach((program, index) => {
      if (!reachable(model, programId(box[index].id)).has(programId(program.id))) model.edges.push({ from: programId(box[index].id), to: programId(program.id), kind: '', ref: true })
    })
  }

  const boxes = [...new Map(ordered.flatMap((program) => {
    const group = groupOf.get(program.id)
    return group ? [[group.id, { id: boxId(group.id), group, own: focusGroup?.id === group.id }] as const] : []
  })).values()]

  return {
    model,
    boxes,
    current: focus.kind === 'event' ? eventId(focus.type) : focus.kind === 'group' ? boxId(focus.id) : ownNode,
    focusPrograms: members.map((member) => programId(member.id)),
    empty: null,
    feeds,
  }
}

/** The paths the group's programs share, which trace together when its screen loads. */
export function groupPaths(paths: FlowPath[], programs: string[]): FlowPath[] {
  return paths.filter((path) => path.ids.some((id) => programs.includes(id)))
}
