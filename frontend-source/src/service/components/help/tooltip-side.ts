export type Side = 'top' | 'right' | 'bottom' | 'left'

/** The tooltip's widest, in pixels: Tailwind's `max-w-xs` and `w-80`, both 20rem. */
const TOOLTIP_WIDTH = 320
/** The gap the tooltip keeps from each edge of the screen, in pixels. */
export const EDGE_GAP = 8
/** The gap between the "?" and the tooltip, the shared content's `sideOffset`. */
const SIDE_OFFSET = 4

/**
 * The side to open on. A tooltip asked to open beside the "?" opens above it
 * when neither side has room for it, as on a phone, since the popover only
 * flips between left and right and can't move a side tooltip sideways, so
 * it would run off the screen. Above or below, it slides along the screen to
 * fit. Where one side has room, the asked side stands and the popover flips
 * to the other if it must.
 */
export function sideWithRoom(side: Side, trigger: Element | null, screenWidth: number): Side {
  if ((side !== 'left' && side !== 'right') || trigger === null) return side
  const rect = trigger.getBoundingClientRect()
  const needed = TOOLTIP_WIDTH + EDGE_GAP + SIDE_OFFSET
  const roomRight = screenWidth - rect.right
  const roomLeft = rect.left
  return roomRight >= needed || roomLeft >= needed ? side : 'top'
}
