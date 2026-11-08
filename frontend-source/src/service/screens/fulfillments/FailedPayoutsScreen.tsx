import { useEffect, useState } from 'react'
import { ArrowLeft } from 'lucide-react'
import { Link } from '@service/components/Link'
import { fulfillmentsApi } from '@service/api/fulfillments'
import type { Payout } from '@core/types/fulfillment'
import { DataTable } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { Button } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'

const PER_PAGE = 10

/**
 * The payouts whose last automatic attempt failed, one row each. The count
 * beside Fulfillments in the menu is this list's row count. The reason comes
 * from the payout, already cleaned of anything shaped like a credential, and
 * the API leaves it null for anyone who does not see the whole org, which
 * reads as a blank cell. A name links to its collaborator page unless the
 * platform says the reader may not open it.
 */
export function FailedPayoutsScreen({ linkCollaborators = true }: { linkCollaborators?: boolean }) {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()
  const [page, setPage] = useState(1)
  const [rows, setRows] = useState<Payout[]>([])
  const [total, setTotal] = useState(0)
  const [totalPages, setTotalPages] = useState(0)
  const [isLoading, setIsLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    let cancelled = false
    setIsLoading(true)
    fulfillmentsApi
      .listFailedPayouts({ page, perPage: PER_PAGE })
      .then((response) => {
        if (cancelled) return
        setRows(response.items)
        setTotal(response.total)
        setTotalPages(response.totalPages)
        setError(null)
        setIsLoading(false)
      })
      .catch((err) => {
        if (cancelled) return
        setError(err instanceof Error ? err.message : translate('Could not load the failed payouts.'))
        setIsLoading(false)
      })
    return () => {
      cancelled = true
    }
    // translate is stable per language and would only repeat the request.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [page])

  const columns: ColumnDef<Payout>[] = [
    {
      id: 'fulfillmentId',
      header: translate('Fulfillment ID'),
      cell: (payout) =>
        payout.fulfillmentId ? (
          <Link to={`/fulfillments/${payout.fulfillmentId}`} className="text-primary hover:underline font-mono">
            #{payout.fulfillmentId}
          </Link>
        ) : null,
    },
    {
      id: 'id',
      header: translate('Payout ID'),
      cell: (payout) => <span className="font-mono">#{payout.id}</span>,
    },
    {
      id: 'value',
      header: translate('Amount'),
      cell: (payout) => <span className="font-medium">{formatMoney(payout.value, payout.currency)}</span>,
    },
    {
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: (payout) => {
        const name = linkedRecordName(payout.collaboratorName, 'collaborator', translate)
        return linkCollaborators ? (
          <Link to={`/collaborators/${payout.collaboratorId}/view`} className="text-primary hover:underline">
            {name}
          </Link>
        ) : (
          <span>{name}</span>
        )
      },
    },
    {
      id: 'reason',
      header: translate('Reason'),
      cell: (payout) => <span className="block min-w-[16rem] text-sm text-destructive break-words">{payout.failureReason ?? ''}</span>,
    },
  ]

  return (
    <div>
      <div className="mb-4">
        <Link to="/fulfillments" className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          {translate('Fulfillments')}
        </Link>
        <h1 className="mt-1 text-2xl font-semibold">{translate('Failed payouts')}</h1>
      </div>

      {error && <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">{error}</div>}

      <DataTable
        columns={columns}
        data={rows}
        isLoading={isLoading}
        emptyMessage={translate('No payouts have failed.')}
      />

      <div className="flex flex-wrap items-center justify-between gap-2 mt-4">
        <p className="text-sm text-muted-foreground">
          Showing {total === 0 ? 0 : (page - 1) * PER_PAGE + 1} to {Math.min(page * PER_PAGE, total)} of {total} results
        </p>
        {totalPages > 1 && (
          <div className="flex gap-2">
            <Button variant="outline" size="sm" disabled={page === 1} onClick={() => setPage(page - 1)}>
              {translate('Previous')}
            </Button>
            <Button variant="outline" size="sm" disabled={page === totalPages} onClick={() => setPage(page + 1)}>
              {translate('Next')}
            </Button>
          </div>
        )}
      </div>
    </div>
  )
}
