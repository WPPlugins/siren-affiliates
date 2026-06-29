import * as React from 'react'
import { Link } from '@service/components/Link'
import { ArrowUpDown, ArrowUp, ArrowDown, Pencil, Trash2 } from 'lucide-react'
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

export interface ColumnDef<T> {
  id: string
  header: string | (() => React.ReactNode)
  sortable?: boolean
  cell: (item: T) => React.ReactNode
  filterKey?: string
  getFilterValue?: (item: T) => string
  className?: string
}

export interface DataTableProps<T extends { id: number }> {
  columns: ColumnDef<T>[]
  data: T[]
  isLoading?: boolean
  emptyMessage?: string

  // Selection
  selectable?: boolean
  selectedIds?: Set<number>
  onSelectionChange?: (ids: Set<number>) => void

  // Hover actions
  getRowHref?: (item: T) => string
  onEdit?: (item: T) => void
  onDelete?: (item: T) => void

  // Sorting
  sortField?: string
  sortOrder?: 'asc' | 'desc'
  onSort?: (field: string) => void
}

export function DataTable<T extends { id: number }>({
  columns,
  data,
  isLoading = false,
  emptyMessage = 'No items found.',
  selectable = false,
  selectedIds = new Set(),
  onSelectionChange,
  getRowHref,
  onEdit,
  onDelete,
  sortField,
  sortOrder,
  onSort,
}: DataTableProps<T>) {
  const hasHoverActions = !!(onEdit || onDelete)
  const allSelected = data.length > 0 && data.every((item) => selectedIds.has(item.id))
  const someSelected = data.some((item) => selectedIds.has(item.id)) && !allSelected

  const handleSelectAll = (checked: boolean) => {
    if (!onSelectionChange) return
    if (checked) {
      const newIds = new Set(selectedIds)
      data.forEach((item) => newIds.add(item.id))
      onSelectionChange(newIds)
    } else {
      const newIds = new Set(selectedIds)
      data.forEach((item) => newIds.delete(item.id))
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
    <div className="border rounded-lg">
      <Table>
        <TableHeader>
          <TableRow>
            {selectable && (
              <TableHead className="w-[40px]">
                <Checkbox
                  checked={allSelected}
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
                  <button
                    onClick={() => onSort(column.id)}
                    className="flex items-center hover:text-foreground"
                  >
                    {renderHeader(column.header)}
                    <SortIcon field={column.id} />
                  </button>
                ) : (
                  renderHeader(column.header)
                )}
              </TableHead>
            ))}
            {hasHoverActions && <TableHead className="w-[1px]" />}
          </TableRow>
        </TableHeader>
        <TableBody>
          {isLoading ? (
            <TableRow>
              <TableCell colSpan={totalColumns} className="text-center py-8">
                <LoadingSpinner />
              </TableCell>
            </TableRow>
          ) : data.length === 0 ? (
            <TableRow>
              <TableCell
                colSpan={totalColumns}
                className="text-center py-8 text-muted-foreground"
              >
                {emptyMessage}
              </TableCell>
            </TableRow>
          ) : (
            data.map((item) => (
              <DataTableRow
                key={item.id}
                item={item}
                columns={columns}
                selectable={selectable}
                isSelected={selectedIds.has(item.id)}
                onSelect={(checked) => handleSelectRow(item.id, checked)}
                getRowHref={getRowHref}
                onEdit={onEdit}
                onDelete={onDelete}
                hasHoverActions={hasHoverActions}
              />
            ))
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
  isSelected: boolean
  onSelect: (checked: boolean) => void
  getRowHref?: (item: T) => string
  onEdit?: (item: T) => void
  onDelete?: (item: T) => void
  hasHoverActions?: boolean
}

function DataTableRow<T extends { id: number }>({
  item,
  columns,
  selectable,
  isSelected,
  onSelect,
  getRowHref,
  onEdit,
  onDelete,
  hasHoverActions,
}: DataTableRowProps<T>) {
  const [isHovered, setIsHovered] = React.useState(false)

  return (
    <TableRow
      data-state={isSelected ? 'selected' : undefined}
      onMouseEnter={() => setIsHovered(true)}
      onMouseLeave={() => setIsHovered(false)}
      className="group"
    >
      {selectable && (
        <TableCell>
          <Checkbox
            checked={isSelected}
            onCheckedChange={(checked) => onSelect(checked === true)}
          />
        </TableCell>
      )}
      {columns.map((column, index) => (
        <TableCell key={column.id} className={column.className}>
          {index === 0 && getRowHref ? (
            <Link
              to={getRowHref(item)}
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
        <TableCell className="text-right">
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
                className="h-8 w-8"
              >
                <Pencil className="h-4 w-4" />
              </Button>
            )}
            {onDelete && (
              <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={() => onDelete(item)}
                className="h-8 w-8 text-destructive hover:text-destructive"
              >
                <Trash2 className="h-4 w-4" />
              </Button>
            )}
          </div>
        </TableCell>
      )}
    </TableRow>
  )
}

DataTable.displayName = 'DataTable'
