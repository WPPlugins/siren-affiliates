/**
 * Program group sorter determines how programs in the group are prioritized
 * when multiple could match a conversion.
 *
 * Based on engagement timing:
 * - newestBindingWins: Most recent engagement gets credit
 * - oldestBindingWins: First engagement gets credit
 */
export type ProgramGroupSorter = 'newestBindingWins' | 'oldestBindingWins'

/**
 * A program group organizes related programs and defines
 * how to prioritize which one takes credit for a conversion.
 */
export interface ProgramGroup {
  id: number
  name: string
  description: string
  sorter: ProgramGroupSorter
  /** IDs of programs in this group */
  programIds?: number[]
}

/**
 * Input for creating or updating a program group.
 */
export interface ProgramGroupInput {
  name: string
  description: string
  sorter: ProgramGroupSorter
  /** IDs of programs to associate with this group */
  programIds?: number[]
}
