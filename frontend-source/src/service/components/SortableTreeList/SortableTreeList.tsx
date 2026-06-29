import { ReactNode, useState } from 'react'
import {
  DndContext,
  type DragEndEvent,
  type DragMoveEvent,
  type DragOverEvent,
  type DragStartEvent,
  KeyboardSensor,
  PointerSensor,
  closestCenter,
  useSensor,
  useSensors,
} from '@dnd-kit/core'
import {
  SortableContext,
  sortableKeyboardCoordinates,
  useSortable,
} from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { GripVertical } from 'lucide-react'
import { projectDepth, type TreeRow } from './projectTreeMove'

export interface SortableTreeListProps<T extends TreeRow> {
  /** Items in DFS order; each must carry its tree depth. */
  items: T[]
  /** Renders the row body. The drag handle + indent are added by the list. */
  renderRow: (item: T) => ReactNode
  /**
   * Fires on drop with the proposed new parent for the active row. The
   * caller validates + applies (e.g. rejecting cycles). null parentId
   * means "re-root."
   */
  onMove: (activeId: string | number, newParentId: string | number | null) => void
  /** Pixels per depth level — controls visual indentation and the
   *  horizontal-delta threshold for reparenting. Default 24. */
  indent?: number
  disabled?: boolean
  dragHandleLabel?: string
}

/**
 * Tree-shaped sortable list. Vertical drag determines where the row
 * lands; horizontal drag delta sets the new depth (and thus the new
 * parent — the nearest preceding row at depth - 1).
 *
 * Sister to {@see SortablePositionList}: that one is flat (one
 * dimension), this one adds the depth axis. Both wrap dnd-kit so
 * callers don't stitch sensors / contexts themselves.
 *
 * Sibling ordering within a parent is the caller's concern — this
 * component only emits "reparent active to P." Most consumers
 * deterministically sort siblings (by id, by display name, etc.)
 * which is sufficient for the cascade calc, which only cares about
 * depth, not sibling order.
 */
export function SortableTreeList<T extends TreeRow>({
  items,
  renderRow,
  onMove,
  indent = 24,
  disabled = false,
  dragHandleLabel = 'Drag to reparent',
}: SortableTreeListProps<T>) {
  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates })
  )

  const [activeId, setActiveId] = useState<string | number | null>(null)
  const [overId, setOverId] = useState<string | number | null>(null)
  const [offsetLeft, setOffsetLeft] = useState(0)

  // The depth the active row would land at if dropped now. Renders
  // the active row at this depth during drag so users see where it'll
  // sit before they release.
  const projection = projectDepth(items, activeId, overId, offsetLeft, indent)

  const handleStart = ({ active }: DragStartEvent) => {
    setActiveId(active.id)
    setOverId(active.id) // start with self as over so projection is defined
  }
  const handleMove = ({ delta }: DragMoveEvent) => {
    setOffsetLeft(delta.x)
  }
  const handleOver = ({ over }: DragOverEvent) => {
    setOverId(over ? over.id : null)
  }
  const reset = () => {
    setActiveId(null)
    setOverId(null)
    setOffsetLeft(0)
  }
  const handleEnd = (event: DragEndEvent) => {
    if (projection && event.over) {
      onMove(event.active.id, projection.parentId)
    }
    reset()
  }
  const handleCancel = () => reset()

  // The "over" row is the drop target. Drop indicator renders just
  // below it at the projected indent so users see where the row will
  // land + at what depth before they release.
  const overIdForIndicator = activeId !== null ? overId : null

  return (
    <DndContext
      sensors={sensors}
      collisionDetection={closestCenter}
      onDragStart={handleStart}
      onDragMove={handleMove}
      onDragOver={handleOver}
      onDragEnd={handleEnd}
      onDragCancel={handleCancel}
    >
      {/*
       * No SortableContext strategy: passing no strategy means rows
       * don't shift around to make room during drag. The active row
       * stays pinned at its original depth (no horizontal jumping
       * as the projected depth changes); a separate drop indicator
       * shows where the row will land + at what depth.
       */}
      <SortableContext items={items.map((i) => String(i.id))}>
        <ul className="space-y-1">
          {items.map((item) => {
            const isActive = String(item.id) === String(activeId)
            const showIndicatorBelow =
              overIdForIndicator !== null && String(item.id) === String(overIdForIndicator)
            return (
              <SortableTreeRow
                key={String(item.id)}
                id={String(item.id)}
                depth={item.depth}
                indent={indent}
                disabled={disabled}
                isActive={isActive}
                dragHandleLabel={dragHandleLabel}
                indicator={
                  showIndicatorBelow && projection ? (
                    <DropIndicator depth={projection.depth} indent={indent} />
                  ) : null
                }
              >
                {renderRow(item)}
              </SortableTreeRow>
            )
          })}
        </ul>
      </SortableContext>
    </DndContext>
  )
}

interface DropIndicatorProps {
  depth: number
  indent: number
}

/**
 * Horizontal drop-marker line shown beneath the over-row during drag.
 * Indented by `depth * indent` so operators see both placement and
 * the projected parent depth at a glance.
 */
function DropIndicator({ depth, indent }: DropIndicatorProps) {
  return (
    <li
      aria-hidden
      style={{ marginLeft: `${depth * indent}px` }}
      className="pointer-events-none flex items-center gap-1.5 px-1"
    >
      <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-primary" />
      <span className="h-0.5 flex-1 rounded-full bg-primary" />
    </li>
  )
}

interface SortableTreeRowProps {
  id: string
  depth: number
  indent: number
  disabled: boolean
  /** True while this row is the one being dragged — kept visually
   *  pinned but dimmed so the drop indicator can do the talking. */
  isActive: boolean
  dragHandleLabel: string
  /** Optional drop indicator rendered immediately under the row. */
  indicator: ReactNode
  children: ReactNode
}

function SortableTreeRow({
  id,
  depth,
  indent,
  disabled,
  isActive,
  dragHandleLabel,
  indicator,
  children,
}: SortableTreeRowProps) {
  const { attributes, listeners, setNodeRef, transform, transition } = useSortable({
    id,
    disabled,
  })

  const style = {
    // Pin the row in place during drag — the indicator handles the
    // "where will this land" feedback. Visually shifting the row
    // mid-drag (as the strategy did) felt like jumping.
    transform: isActive ? undefined : CSS.Transform.toString(transform),
    transition: isActive ? undefined : transition,
    opacity: isActive ? 0.4 : 1,
    marginLeft: `${depth * indent}px`,
  }

  return (
    <>
      <li
        ref={setNodeRef}
        style={style}
        className="flex items-center gap-2 rounded-md border border-border bg-background p-2"
      >
        <button
          type="button"
          aria-label={dragHandleLabel}
          className="flex h-8 w-8 shrink-0 cursor-grab items-center justify-center rounded text-muted-foreground hover:bg-muted active:cursor-grabbing disabled:cursor-not-allowed disabled:opacity-50"
          disabled={disabled}
          {...attributes}
          {...listeners}
        >
          <GripVertical className="h-4 w-4" aria-hidden />
        </button>
        <div className="flex-1 min-w-0">{children}</div>
      </li>
      {indicator}
    </>
  )
}
