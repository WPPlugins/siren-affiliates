import type { DistributorSaleMetricLimit } from '@core/types/distributor'
import type { EventChartDistributor, EventChartGroup, EventChartProgram } from './event-graph'

/**
 * Whether a program's awarded sales feed a distributor's `awardedSale`
 * metric, so the event chart draws an edge from the program to it.
 *
 * Contract:
 * - False when the distributor has no `fedBy`.
 * - True when `fedBy.programScope` is `any`: every program feeds it.
 * - Under any other scope, true when `fedBy.programIds` holds the program's
 *   id, or `fedBy.programGroupIds` holds a group whose `programIds` holds
 *   the program's id.
 * - False otherwise, so `listed` with empty lists draws no edge.
 *
 * Mirrors `AwardedSaleProgramLimit::allows()` on the backend. It judges one
 * distributor at a time.
 */
export function awardedSaleFeeds(
  distributor: Pick<EventChartDistributor, 'fedBy'>,
  program: Pick<EventChartProgram, 'id'>,
  groups: Pick<EventChartGroup, 'id' | 'programIds'>[],
): boolean {
  const fedBy = distributor.fedBy
  if (!fedBy) return false
  if (fedBy.programScope === 'any') return true
  if (fedBy.programIds.includes(program.id)) return true
  return groups.some((group) => fedBy.programGroupIds.includes(group.id) && group.programIds.includes(program.id))
}

/**
 * A distributor's `fedBy` from the program limits of its sale metrics, as a
 * distributor read sends them in `saleMetricLimits`. Two sale metrics give
 * one answer, since a sale either one counts feeds the distributor: `any`
 * when either counts every program, otherwise every program and group either
 * names. Null with no sale metric, and when the limits could not be read.
 */
export function fedByOf(limits: DistributorSaleMetricLimit[] | null | undefined): EventChartDistributor['fedBy'] {
  if (!limits || limits.length === 0) return null
  if (limits.some((limit) => limit.programScope === 'any')) return { programScope: 'any', programIds: [], programGroupIds: [] }

  return {
    programScope: 'listed',
    programIds: [...new Set(limits.flatMap((limit) => limit.programIds))],
    programGroupIds: [...new Set(limits.flatMap((limit) => limit.programGroupIds))],
  }
}
