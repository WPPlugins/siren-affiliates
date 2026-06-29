import { useEffect, useState } from 'react'
import { Link } from '@service/components/Link'
import { useFulfillmentsStore } from '@service/stores/fulfillments'
import type { Fulfillment } from '@core/types/fulfillment'
import { DataTable } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import {
  Button,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { useTranslation } from '@service/i18n'

type SortField = 'dateCreated'
type SortOrder = 'asc' | 'desc'

export function FulfillmentsListScreen() {
  const { translate } = useTranslation()
  const {
    items,
    total,
    page,
    perPage,
    totalPages,
    isLoading,
    error,
    fetchList,
  } = useFulfillmentsStore()

  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')

  useEffect(() => {
    fetchList({
      page: 1,
      perPage: localPerPage,
      orderBy: sortField,
      order: sortOrder,
    })
  }, [fetchList, localPerPage, sortField, sortOrder])

  const buildParams = (overrides: Partial<{
    page: number
    perPage: number
    orderBy: string
    order: 'asc' | 'desc'
  }> = {}) => ({
    page: overrides.page ?? 1,
    perPage: overrides.perPage ?? localPerPage,
    orderBy: overrides.orderBy ?? sortField,
    order: overrides.order ?? sortOrder,
  })

  const handlePageChange = (newPage: number) => {
    fetchList(buildParams({ page: newPage }))
  }

  const handlePerPageChange = (value: string) => {
    const newPerPage = parseInt(value)
    setLocalPerPage(newPerPage)
    fetchList(buildParams({ perPage: newPerPage }))
  }

  const handleSort = (field: string) => {
    const newOrder = sortField === field && sortOrder === 'asc' ? 'desc' : 'asc'
    setSortField(field as SortField)
    setSortOrder(newOrder)
  }

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  }

  const columns: ColumnDef<Fulfillment>[] = [
    {
      id: 'id',
      header: translate('Fulfillment ID'),
      cell: (fulfillment) => (
        <Link
          to={`/fulfillments/${fulfillment.id}`}
          className="text-primary hover:underline font-mono"
        >
          #{fulfillment.id}
        </Link>
      ),
    },
    {
      id: 'paidCount',
      header: translate('Paid'),
      cell: (fulfillment) => (
        <span className="text-green-600 dark:text-green-400 font-medium">
          {fulfillment.paidCount ?? 0}
        </span>
      ),
    },
    {
      id: 'unpaidCount',
      header: translate('Unpaid'),
      cell: (fulfillment) => (
        <span className="text-yellow-600 dark:text-yellow-400 font-medium">
          {fulfillment.unpaidCount ?? 0}
        </span>
      ),
    },
    {
      id: 'dateCreated',
      header: translate('Created'),
      sortable: true,
      cell: (fulfillment) => (
        <span className="text-sm text-muted-foreground">
          {formatDate(fulfillment.dateCreated)}
        </span>
      ),
    },
  ]

  return (
    <div>
      <div className="flex items-center justify-between mb-4">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Fulfillments')}
          <HelpTooltip topic="what-is-fulfillment" side="right" />
        </h1>
        <ActivityDrawer sourceType="fulfillment" contextLabel="all fulfillments" />
      </div>

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}


      <DataTable
        columns={columns}
        data={items}
        isLoading={isLoading}
        emptyMessage={translate('No fulfillments found.')}
        getRowHref={(fulfillment) => `/fulfillments/${fulfillment.id}`}
        sortField={sortField}
        sortOrder={sortOrder}
        onSort={handleSort}
      />

      <div className="flex items-center justify-between mt-4">
        <div className="flex items-center gap-4">
          <p className="text-sm text-muted-foreground">
            Showing {total === 0 ? 0 : (page - 1) * perPage + 1} to {Math.min(page * perPage, total)} of{' '}
            {total} results
          </p>
          <div className="flex items-center gap-2">
            <span className="text-sm text-muted-foreground">{translate('Per page:')}</span>
            <Select value={localPerPage.toString()} onValueChange={handlePerPageChange}>
              <SelectTrigger className="w-[80px] h-8">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="10">10</SelectItem>
                <SelectItem value="25">25</SelectItem>
                <SelectItem value="50">50</SelectItem>
                <SelectItem value="100">100</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>
        {totalPages > 1 && (
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={page === 1}
              onClick={() => handlePageChange(page - 1)}
            >
              {translate('Previous')}
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page === totalPages}
              onClick={() => handlePageChange(page + 1)}
            >
              {translate('Next')}
            </Button>
          </div>
        )}
      </div>
    </div>
  )
}
