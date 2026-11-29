import * as React from 'react'
import { useNavigate } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { Archive, ArrowUpDown, ArrowUp, ArrowDown, Pencil, Trash2 } from 'lucide-react'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
  Button,
  Checkbox,
  LoadingSpinner,
} from '@service/components/ui'
import { cn } from '@service/components/lib/utils'
import { useTourSample } from '@service/contexts/tour-sample'
import { TourSampleBadge, TourSampleBanner } from '@service/components/tour-sample'
import { usePermits } from '@service/components/permissions'

export interface ColumnDef<T> {
  id: string
  header: string | (() => React.ReactNode)
  sortable?: boolean
  /**
   * Optional non-sortable adornment (e.g. a HelpTooltip) rendered as a sibling
   * of the sort control inside the header cell. Sortable headers wrap their
   * label in a <button>, so an interactive element placed in `header` itself
   * would nest a <button> inside a <button>; use this slot for those instead.
   */
  headerAdornment?: React.ReactNode
  cell: (item: T) => React.ReactNode
  filterKey?: string
  getFilterValue?: (item: T) => string
  className?: string
}

export interface DataTableProps<T extends { id: number }> {
  columns: ColumnDef<T>[]
  data: T[]
  isLoading?: boolean
  /** What the table says with no rows: plain text, or a block such as an empty state. */
  emptyMessage?: React.ReactNode

  // Selection
  selectable?: boolean
  selectedIds?: Set<number>
  onSelectionChange?: (ids: Set<number>) => void
  /**
   * Rows this returns false for get no checkbox, and "select all" leaves them
   * out. For a record no bulk action applies to yet.
   */
  isRowSelectable?: (item: T) => boolean
  /**
   * Rows this returns true for keep their checkbox, disabled and unticked,
   * and "select all" leaves them out. For a record a bulk action can't
   * change now, but that the person should see is there.
   */
  isRowSelectionLocked?: (item: T) => boolean
  /**
   * What a screen reader calls a row, for its checkbox: "Select Alice Smith".
   * Defaults to the record's name, or its id when it has no name.
   */
  getRowLabel?: (item: T) => string

  /**
   * The kind of records this list holds, such as `obligations`, so the
   * product tour can show its example records in place of an empty list.
   */
  sampleKey?: string
  /** The rows are the product tour's example records, drawn as examples. */
  sample?: boolean

  // Hover actions
  getRowHref?: (item: T) => string
  /**
   * With `getRowHref`, opens that address from anywhere on the row, not just
   * its first cell, so a row has one target. A click on a link, button or
   * field inside the row keeps its own meaning. The row takes focus and Enter
   * opens it, so the keyboard reaches what the mouse does. Off unless a
   * screen asks, so no other table changes. It follows the router, so it is
   * for screens outside WordPress.
   * Packet pkt/1075-v2-my-orgs-table.
   */
  wholeRowOpensHref?: boolean
  /**
   * The id of an element that describes the first cell's row link (its
   * `aria-describedby`), so the link's name stays short while a description
   * carries more. Return undefined for none.
   */
  getRowLinkDescribedBy?: (item: T) => string | undefined
  onEdit?: (item: T) => void
  onDelete?: (item: T) => void
  /**
   * Why a row's edit and delete are locked, such as a record being deleted
   * in the background, or undefined when they are not. A locked row shows
   * both disabled, with the reason as their title.
   */
  getRowActionsLock?: (item: T) => string | undefined
  /**
   * Classes for the hover edit and delete column, such as
   * `hidden md:table-cell` for a screen that puts its row actions under the
   * name on a phone, where hover never happens.
   */
  actionsClassName?: string
  /**
   * What a row's remove button does to that row, for a list whose remove
   * archives some rows. `archive` draws an archive box named "Archive" and
   * needs `update` on `recordTarget`, as an archive is a change. Rows
   * default to `delete`, the trash can named "Delete".
   */
  removeAction?: (item: T) => RemoveAction
  /**
   * The grant target the rows are, by its stable key, such as `program`.
   * With it, the row's edit button needs `update` on it, its delete button
   * needs `delete`, and the selection checkboxes need one of the two, so a
   * role that can change none of the rows sees them read only.
   */
  recordTarget?: string
  /**
   * A bulk action only reads the selected rows, such as Export CSV, so a
   * role that may read `recordTarget` keeps the selection checkboxes too.
   */
  selectionReads?: boolean

  // Sorting
  sortField?: string
  sortOrder?: 'asc' | 'desc'
  onSort?: (field: string) => void

  /**
   * Detail shown in a full-width row under a row, such as the items a payout
   * paid. Return null for a row that shows none. The screen keeps which rows
   * are open and gives each a button with aria-expanded to toggle it.
   */
  renderExpanded?: (item: T) => React.ReactNode

  /**
   * The row for the record the screen is about, such as the collaborator
   * whose metric is open beside a leaderboard. It is shaded and marked with
   * aria-current, so it can be found at a glance and by a screen reader.
   */
  currentRowId?: number

  /**
   * The tour spot each row is, such as `payout-row`, so a tour step can point
   * at a row. Each row also carries its record's id in `data-tour-record`,
   * so a step can point at one record's row.
   */
  rowTour?: string

  /** What a screen reader calls the table, for a screen that holds more than one. */
  ariaLabel?: string
}

/** What a row's remove button does: delete the record, or archive it. */
export type RemoveAction = 'delete' | 'archive'

export function DataTable<T extends { id: number }>({
  columns,
  data: records,
  isLoading = false,
  emptyMessage = 'No items found.',
  selectable: selectableOffered = false,
  selectedIds = new Set(),
  onSelectionChange,
  isRowSelectable,
  isRowSelectionLocked,
  getRowLabel = defaultRowLabel,
  getRowHref,
  wholeRowOpensHref = false,
  getRowLinkDescribedBy,
  onEdit: editRecord,
  onDelete: deleteRecord,
  getRowActionsLock,
  actionsClassName,
  removeAction,
  recordTarget,
  selectionReads = false,
  sortField,
  sortOrder,
  onSort,
  renderExpanded,
  sampleKey,
  sample = false,
  currentRowId,
  rowTour,
  ariaLabel,
}: DataTableProps<T>) {
  // The tour's example records stand in for an empty list, and never for
  // real ones. They can't be selected, opened or changed.
  const tourRows = useTourSample<T[]>(sampleKey)
  const showsSample = sample || (tourRows !== null && !isLoading && records.length === 0)
  const data = !sample && showsSample && tourRows ? tourRows : records
  const permits = usePermits()
  const mayUpdate = recordTarget === undefined || permits('update', recordTarget)
  const mayDelete = recordTarget === undefined || permits('delete', recordTarget)
  const onEdit = showsSample || !mayUpdate ? undefined : editRecord
  const onDelete = showsSample ? undefined : deleteRecord
  // A row's remove needs `delete`, or `update` when it archives.
  const removeOf = (item: T): RemoveAction => removeAction?.(item) ?? 'delete'
  const mayRemove = (item: T) => (removeOf(item) === 'archive' ? mayUpdate : mayDelete)
  const mayRead = recordTarget === undefined || permits('read', recordTarget)
  const selectable = selectableOffered && (mayUpdate || mayDelete || (selectionReads && mayRead))
  const hasHoverActions = !!(onEdit || (onDelete && (mayDelete || (removeAction !== undefined && mayUpdate))))
  const selectableRows = (isRowSelectable ? data.filter(isRowSelectable) : data).filter((item) => !isRowSelectionLocked?.(item))
  const allSelected = selectableRows.length > 0 && selectableRows.every((item) => selectedIds.has(item.id))
  const someSelected = selectableRows.some((item) => selectedIds.has(item.id)) && !allSelected

  const handleSelectAll = (checked: boolean) => {
    if (!onSelectionChange) return
    if (checked) {
      const newIds = new Set(selectedIds)
      selectableRows.forEach((item) => newIds.add(item.id))
      onSelectionChange(newIds)
    } else {
      const newIds = new Set(selectedIds)
      selectableRows.forEach((item) => newIds.delete(item.id))
      onSelectionChange(newIds)
    }
  }

  const handleSelectRow = (id: number, checked: boolean) => {
    if (!onSelectionChange) return
    const newIds = new Set(selectedIds)
    if (checked) {
      newIds.add(id)
    } else {
      newIds.delete(id)
    }
    onSelectionChange(newIds)
  }

  const SortIcon = ({ field }: { field: string }) => {
    if (sortField !== field) {
      return <ArrowUpDown className="ml-1 h-4 w-4 text-muted-foreground" />
    }
    return sortOrder === 'asc' ? (
      <ArrowUp className="ml-1 h-4 w-4" />
    ) : (
      <ArrowDown className="ml-1 h-4 w-4" />
    )
  }

  const renderHeader = (header: string | (() => React.ReactNode)) => {
    return typeof header === 'function' ? header() : header
  }

  const totalColumns =
    columns.length + (selectable ? 1 : 0) + (hasHoverActions ? 1 : 0)

  return (
    // The product tour points at a list once it has rows.
    <div
      className="border rounded-lg"
      data-tour={data.length > 0 ? 'list' : 'list-empty'}
      data-tour-sample={showsSample ? 'true' : undefined}
    >
      {/* A screen that passes its own example rows shows its own notice. */}
      {showsSample && !sample && <TourSampleBanner className="rounded-t-lg border-b" />}
      <Table aria-label={ariaLabel}>
        <TableHeader>
          <TableRow>
            {selectable && (
              <TableHead className="w-[40px]">
                <Checkbox
                  checked={allSelected}
                  disabled={selectableRows.length === 0 || showsSample}
                  aria-label="Select all rows"
                  ref={(el) => {
                    if (el) {
                      // Handle indeterminate state
                      const input = el.querySelector('button')
                      if (input) {
                        (input as HTMLButtonElement).dataset.state = someSelected
                          ? 'indeterminate'
                          : allSelected
                            ? 'checked'
                            : 'unchecked'
                      }
                    }
                  }}
                  onCheckedChange={(checked) => handleSelectAll(checked === true)}
                />
              </TableHead>
            )}
            {columns.map((column) => (
              <TableHead key={column.id} className={column.className}>
                {column.sortable && onSort ? (
                  <span className="inline-flex items-center">
                    <button
                      onClick={() => onSort(column.id)}
                      className="flex items-center hover:text-foreground"
                    >
                      {renderHeader(column.header)}
                      <SortIcon field={column.id} />
                    </button>
                    {column.headerAdornment}
                  </span>
                ) : (
                  <>
                    {renderHeader(column.header)}
                    {column.headerAdornment}
                  </>
                )}
              </TableHead>
            ))}
            {hasHoverActions && <TableHead className={cn('w-[1px]', actionsClassName)} />}
          </TableRow>
        </TableHeader>
        <TableBody>
          {isLoading ? (
            <TableRow>
              <TableCell colSpan={totalColumns} className="text-center py-8">
                <div className="sticky left-0 w-[100cqw]">
                  <LoadingSpinner />
                </div>
              </TableCell>
            </TableRow>
          ) : data.length === 0 ? (
            <TableRow>
              <TableCell
                colSpan={totalColumns}
                className="text-center py-8 text-muted-foreground"
              >
                {/* A wide table scrolls, so the message stays at the left edge and as wide as the box that scrolls. */}
                <div className="sticky left-0 w-[100cqw] px-4">{emptyMessage}</div>
              </TableCell>
            </TableRow>
          ) : (
            data.map((item) => {
              const expanded = renderExpanded ? renderExpanded(item) : null
              return (
                <React.Fragment key={item.id}>
                  <DataTableRow
                    item={item}
                    columns={columns}
                    selectable={selectable}
                    canSelect={isRowSelectable ? isRowSelectable(item) : true}
                    locked={isRowSelectionLocked?.(item) === true}
                    isSelected={selectedIds.has(item.id)}
                    onSelect={(checked) => handleSelectRow(item.id, checked)}
                    rowLabel={getRowLabel(item)}
                    getRowHref={getRowHref}
                    wholeRowOpensHref={wholeRowOpensHref}
                    getRowLinkDescribedBy={getRowLinkDescribedBy}
                    onEdit={onEdit}
                    onDelete={onDelete && mayRemove(item) ? onDelete : undefined}
                    actionsLock={getRowActionsLock?.(item)}
                    removeAction={removeOf(item)}
                    hasHoverActions={hasHoverActions}
                    actionsClassName={actionsClassName}
                    isSample={showsSample}
                    isCurrent={currentRowId !== undefined && item.id === currentRowId}
                    rowTour={rowTour}
                  />
                  {expanded !== null && expanded !== undefined && (
                    <TableRow className="hover:bg-transparent">
                      <TableCell colSpan={totalColumns} className="bg-muted/30">
                        {expanded}
                      </TableCell>
                    </TableRow>
                  )}
                </React.Fragment>
              )
            })
          )}
        </TableBody>
      </Table>
    </div>
  )
}

interface DataTableRowProps<T extends { id: number }> {
  item: T
  columns: ColumnDef<T>[]
  selectable: boolean
  /** False for a row the table shows but will not let anyone select. */
  canSelect: boolean
  /** True for a row whose checkbox shows disabled and unticked. */
  locked?: boolean
  isSelected: boolean
  onSelect: (checked: boolean) => void
  /** The name the row's checkbox is announced with. */
  rowLabel: string
  getRowHref?: (item: T) => string
  wholeRowOpensHref?: boolean
  getRowLinkDescribedBy?: (item: T) => string | undefined
  onEdit?: (item: T) => void
  onDelete?: (item: T) => void
  /** Why this row's edit and delete are disabled, or undefined. */
  actionsLock?: string
  removeAction?: RemoveAction
  hasHoverActions?: boolean
  actionsClassName?: string
  /** An example record from the product tour: marked, shaded, and not interactive. */
  isSample?: boolean
  /** The row for the record the screen is about. */
  isCurrent?: boolean
  /** The tour spot the row is. */
  rowTour?: string
}

/**
 * Names a row for its checkbox from the fields most records carry. A checkbox
 * with no name is announced as just "checkbox", once per row.
 */
function defaultRowLabel(item: { id: number }): string {
  const record = item as { id: number; name?: unknown; fullName?: unknown; email?: unknown }
  const name = [record.name, record.fullName, record.email].find(
    (value): value is string => typeof value === 'string' && value.trim() !== ''
  )

  return name ?? `#${record.id}`
}

function DataTableRow<T extends { id: number }>({
  item,
  columns,
  selectable,
  canSelect,
  locked = false,
  isSelected,
  onSelect,
  rowLabel,
  getRowHref,
  wholeRowOpensHref = false,
  getRowLinkDescribedBy,
  onEdit,
  onDelete,
  actionsLock,
  removeAction = 'delete',
  hasHoverActions,
  actionsClassName,
  isSample = false,
  isCurrent = false,
  rowTour,
}: DataTableRowProps<T>) {
  const [isHovered, setIsHovered] = React.useState(false)
  // An example row shows a ticked box where the tour explains selecting.
  const sampleSelected = isSample && (item as { tourSelected?: boolean }).tourSelected === true

  const renderRow = (opened: RowOpensProps = {}) => (
    <TableRow
      {...opened}
      data-state={isSelected || sampleSelected ? 'selected' : undefined}
      onMouseEnter={() => setIsHovered(true)}
      onMouseLeave={() => setIsHovered(false)}
      aria-current={isCurrent ? 'true' : undefined}
      data-tour={rowTour}
      data-tour-record={rowTour ? item.id : undefined}
      className={cn(
        'group',
        opened.className,
        isSample && 'bg-primary/5 hover:bg-primary/5',
        // The soft accent the sidebar marks the open page with, and nothing louder.
        isCurrent && 'bg-accent hover:bg-accent'
      )}
      // Nothing in an example row can be clicked or reached with the keyboard.
      {...(isSample ? { inert: '', 'data-tour-sample-row': 'true' } : {})}
    >
      {selectable && (
        <TableCell>
          {canSelect && (
            <Checkbox
              checked={!locked && (isSelected || sampleSelected)}
              disabled={isSample || locked}
              aria-label={`Select ${rowLabel}`}
              onCheckedChange={(checked) => onSelect(checked === true)}
            />
          )}
        </TableCell>
      )}
      {columns.map((column, index) => (
        <TableCell key={column.id} className={column.className}>
          {index === 0 && isSample ? (
            <span className="inline-flex items-center gap-2">
              {column.cell(item)}
              <TourSampleBadge />
            </span>
          ) : index === 0 && getRowHref ? (
            <Link
              to={getRowHref(item)}
              aria-describedby={getRowLinkDescribedBy?.(item)}
              
              // With the whole row opening it, the row is the one tab stop.
              tabIndex={wholeRowOpensHref ? -1 : undefined}
              className="font-medium text-primary hover:underline"
            >
              {column.cell(item)}
            </Link>
          ) : (
            column.cell(item)
          )}
        </TableCell>
      ))}
      {hasHoverActions && (
        <TableCell className={cn('text-right', actionsClassName)}>
          <div
            className={cn(
              'flex gap-1 justify-end transition-opacity',
              isHovered ? 'opacity-100' : 'opacity-0'
            )}
          >
            {onEdit && (
              <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={() => onEdit(item)}
                disabled={actionsLock !== undefined}
                title={actionsLock}
                className="h-8 w-8"
                aria-label="Edit"
              >
                <Pencil className="h-4 w-4" />
              </Button>
            )}
            {onDelete && removeAction === 'archive' && (
              <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={() => onDelete(item)}
                disabled={actionsLock !== undefined}
                className="h-8 w-8"
                aria-label="Archive"
                title={actionsLock ?? 'Archive'}
              >
                <Archive className="h-4 w-4" />
              </Button>
            )}
            {onDelete && removeAction === 'delete' && (
              <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={() => onDelete(item)}
                disabled={actionsLock !== undefined}
                title={actionsLock}
                className="h-8 w-8 text-destructive hover:text-destructive"
                aria-label="Delete"
              >
                <Trash2 className="h-4 w-4" />
              </Button>
            )}
          </div>
        </TableCell>
      )}
    </TableRow>
  )

  const opensHref = wholeRowOpensHref && getRowHref && !isSample ? getRowHref(item) : null

  return opensHref === null ? renderRow() : <RowOpensHref href={opensHref}>{renderRow}</RowOpensHref>
}

type RowOpensProps = Pick<React.HTMLAttributes<HTMLTableRowElement>, 'className' | 'tabIndex' | 'onClick' | 'onKeyDown'>

/** What inside a row keeps its own meaning when the row opens an address. */
const OWN_MEANING = 'a, button, input, select, textarea, label, [role="button"], [role="checkbox"], [role="menuitem"]'

/**
 * Makes one row open `href` from a click anywhere on it, or Enter on the
 * focused row. It lives apart from the row because it reads the router, which
 * a table that never opens rows by address does not need.
 */
function RowOpensHref({ href, children }: { href: string; children: (props: RowOpensProps) => React.ReactNode }) {
  const navigate = useNavigate()

  return children({
    className: 'cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
    tabIndex: 0,
    onClick: (event) => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
      const target = event.target as Element
      const inner = target.closest(OWN_MEANING)
      if (inner !== null && event.currentTarget.contains(inner)) return
      // Selecting text in a row is not a request to open it.
      if (window.getSelection()?.toString()) return
      navigate(href)
    },
    onKeyDown: (event) => {
      if (event.key === 'Enter' && event.target === event.currentTarget) navigate(href)
    },
  }) as React.ReactElement
}

DataTable.displayName = 'DataTable'
