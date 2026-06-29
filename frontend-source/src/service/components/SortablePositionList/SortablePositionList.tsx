import { ReactNode, useId } from 'react'
import {
  DndContext,
  type DragEndEvent,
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
  verticalListSortingStrategy,
} from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { GripVertical } from 'lucide-react'

/**
 * Pure reorder helper — moves the `active`-id item to the position of
 * the `over`-id item. Returns the original array reference (not a copy)
 * when the move is a no-op so callers can cheaply skip `onReorder`.
 *
 * Extracted from the drag-end handler so the math is unit-testable
 * without jsdom needing layout primitives dnd-kit's sensors require.
 */
export function reorderByIds<T extends { id: number | string }>(
  items: T[],
  activeId: string,
  overId: string
): T[] {
  if (activeId === overId) return items

  const oldIndex = items.findIndex((item) => String(item.id) === activeId)
  const newIndex = items.findIndex((item) => String(item.id) === overId)
  if (oldIndex === -1 || newIndex === -1) return items

  const next = items.slice()
  const [moved] = next.splice(oldIndex, 1)
  next.splice(newIndex, 0, moved)
  return next
}

export interface SortablePositionListProps<T extends { id: number | string }> {
  /** Items rendered in the order the caller passes them. */
  items: T[]
  /** Renders the row body. The drag handle is rendered separately. */
  renderRow: (item: T, index: number) => ReactNode
  /**
   * Fires when the user finishes a drag with a new order. Receives the
   * items in their new order; the caller is responsible for persisting
   * positions (e.g. by re-numbering 1..N from this array).
   */
  onReorder: (newOrder: T[]) => void
  /** Disables drag interactions and dims the handle. */
  disabled?: boolean
  /** Optional aria-label for the drag-handle button. */
  dragHandleLabel?: string
}

/**
 * Vertical drag-and-drop list. Wraps dnd-kit so callers don't have to
 * stitch sensors / contexts / sortable hooks themselves; they pass items
 * and a row renderer and get reorder callbacks.
 *
 * Stable item ids are required (string or number). The caller owns
 * persistence — this component never mutates anything itself; it just
 * computes the post-drag order and hands it back via `onReorder`.
 */
export function SortablePositionList<T extends { id: number | string }>({
  items,
  renderRow,
  onReorder,
  disabled = false,
  dragHandleLabel = 'Drag to reorder',
}: SortablePositionListProps<T>) {
  const sensors = useSensors(
    useSensor(PointerSensor, {
      activationConstraint: { distance: 5 },
    }),
    useSensor(KeyboardSensor, {
      coordinateGetter: sortableKeyboardCoordinates,
    })
  )

  const handleDragEnd = (event: DragEndEvent) => {
    const { active, over } = event
    if (!over) return
    const next = reorderByIds(items, String(active.id), String(over.id))
    if (next !== items) onReorder(next)
  }

  return (
    <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={handleDragEnd}>
      <SortableContext
        items={items.map((item) => String(item.id))}
        strategy={verticalListSortingStrategy}
      >
        <ul className="space-y-1">
          {items.map((item, index) => (
            <SortableRow
              key={String(item.id)}
              id={String(item.id)}
              disabled={disabled}
              dragHandleLabel={dragHandleLabel}
            >
              {renderRow(item, index)}
            </SortableRow>
          ))}
        </ul>
      </SortableContext>
    </DndContext>
  )
}

interface SortableRowProps {
  id: string
  disabled: boolean
  dragHandleLabel: string
  children: ReactNode
}

function SortableRow({ id, disabled, dragHandleLabel, children }: SortableRowProps) {
  const handleId = useId()
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({
    id,
    disabled,
  })

  const style = {
    transform: CSS.Transform.toString(transform),
    transition,
    opacity: isDragging ? 0.6 : 1,
  }

  return (
    <li
      ref={setNodeRef}
      style={style}
      className="flex items-center gap-2 rounded-md border border-border bg-background p-2"
    >
      <button
        type="button"
        id={handleId}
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
  )
}
