import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import type { CollaboratorGroupStructureOption } from '@core/types/collaborator-group'
import { fill, namesList } from '@service/i18n/text'
import type { EditorTranslation } from './types'

/** What the editor knows about who can earn. */
export interface EarnerSource {
  /** The bound collaborator group's id, or null when collaborators are picked one by one. */
  collaboratorGroupId: number | null
  /** The bound group's structure id, such as `linear`, or null when no group is bound or it is not loaded yet. */
  groupStructure: string | null
}

/**
 * The calculation strategies the editor may offer for one engagement type or
 * metric.
 *
 * A strategy that needs walker capabilities, such as an upline cascade, is
 * offered only when all three of these hold:
 *
 * 1. The plan allows cascades (`cascadeAllowed`).
 * 2. A collaborator group is bound (`earners.collaboratorGroupId` is set).
 * 3. The bound group's structure (`earners.groupStructure`, looked up in
 *    `structures`) provides every walker capability the strategy needs.
 *
 * Strategies that need no capability are always offered. The same three
 * conditions decide every engagement type and every metric, so a program
 * with collaborators picked one by one is never offered a cascade.
 *
 * A strategy already saved on the record (`current`) stays in the list even
 * when it no longer qualifies, so opening an older program never drops its
 * setting without a word. The order of `options` is kept.
 */
export function offeredCalculations(
  options: CalculationStrategyOption[],
  earners: EarnerSource,
  structures: CollaboratorGroupStructureOption[],
  cascadeAllowed: boolean,
  current?: string,
): CalculationStrategyOption[] {
  const provided =
    cascadeAllowed && earners.collaboratorGroupId !== null && earners.groupStructure !== null
      ? structures.find((structure) => structure.id === earners.groupStructure)?.providedWalkerCapabilities
      : undefined

  return options.filter((option) => {
    const required = option.requiredWalkerCapabilities ?? []
    if (required.length === 0 || option.id === current) return true
    return provided !== undefined && required.every((capability) => provided.includes(capability))
  })
}

/** The most cascade levels a binding takes. Mirrors CascadeCalculationService::MAX_LAYERS. */
export const MAX_CASCADE_LEVELS = 5

/**
 * The one-line summary of a cascade's levels, such as
 * "3 levels above the collaborator: 100, 50 and 25 points".
 *
 * It is one translated template, filled after translating:
 * `fill(i18n.translatePlural('{count} level above the collaborator: {points}
 * points', '{count} levels above the collaborator: {points} points', count),
 * { count, points })`, with the points joined by `namesList` from the events
 * labels. No paying level reads `i18n.translate('No levels pay yet')`.
 *
 * When the levels are money, as under a bonus on each person's own results,
 * `formatAmount` names each stored amount and the template reads
 * '{count} levels above the collaborator: {amounts}', so 30000 reads $300.00.
 *
 * Levels are read in order from `pointsAtLayer1`. The first level at 0 or
 * missing stops the cascade, so the levels after it are not counted even
 * when set.
 */
export function cascadeSummary(args: Record<string, unknown>, i18n: EditorTranslation, formatAmount?: (stored: number) => string): string {
  const levels = cascadeLevels(args)
  if (levels.length === 0) return i18n.translate('No levels pay yet')

  if (formatAmount) {
    const template = i18n.translatePlural('{count} level above the collaborator: {amounts}', '{count} levels above the collaborator: {amounts}', levels.length)
    return fill(template, { count: levels.length, amounts: namesList(levels.map(formatAmount), i18n.translate) })
  }

  const template = i18n.translatePlural(
    '{count} level above the collaborator: {points} points',
    '{count} levels above the collaborator: {points} points',
    levels.length,
  )
  return fill(template, { count: levels.length, points: namesList(levels.map(String), i18n.translate) })
}

/** The amounts of a cascade's paying levels, in order, up to the first level that pays nothing. */
export function cascadeLevels(args: Record<string, unknown>): number[] {
  const levels: number[] = []
  for (let layer = 1; layer <= MAX_CASCADE_LEVELS; layer++) {
    const value = Number(args[`pointsAtLayer${layer}`])
    if (!(value > 0)) break
    levels.push(value)
  }

  return levels
}
