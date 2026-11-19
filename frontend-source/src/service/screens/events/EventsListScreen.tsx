import { useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import type { TriggerEvent, TriggerEventStatus } from '@core/types/trigger-event'
import { triggerEventsApi } from '@service/api/trigger-events'
import { DataTable, FilterContextBanner, FilterLink } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { HelpTooltip } from '@service/components/help'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@service/components/ui'
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'
import { eventPath, needsWords, statusColors, statusLabels } from './labels'

/** A row of the table, whose rows want a number for an id. An event's id is `eventId`. */
type EventRow = Omit<TriggerEvent, 'id'> & { id: number; eventId: string }

const STATUSES: TriggerEventStatus[] = ['available', 'needs_integration', 'needs_upgrade', 'archived']

function isStatus(value: string | null): value is TriggerEventStatus {
  return STATUSES.includes(value as TriggerEventStatus)
}

/**
 * Track > Events: what this setup can trigger with its programs, and what it
 * could with an integration or a higher edition. The server works out every
 * status, so this holds one short list and filters it here.
 */
export function EventsListScreen() {
  const { translate } = useTranslation()
  const { extensions } = usePlatform()
  const ListActions = extensions.eventsListActions
  const ListNotice = extensions.eventsListNotice
  const [searchParams, setSearchParams] = useSearchParams()
  const [events, setEvents] = useState<TriggerEvent[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  const param = searchParams.get('status')
  const statusFilter = isStatus(param) ? param : 'all'
  const labels = statusLabels(translate)

  useEffect(() => {
    let cancelled = false

    triggerEventsApi
      .list()
      .then((response) => {
        if (cancelled) return
        setEvents(response.events)
        setIsLoading(false)
      })
      .catch((err: unknown) => {
        if (cancelled) return
        setError(err instanceof Error ? err.message : translate('Failed to fetch events'))
        setIsLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [translate])

  const rows = useMemo<EventRow[]>(
    () =>
      events
        .filter((event) => statusFilter === 'all' || event.status === statusFilter)
        .map((event, index) => ({ ...event, id: index + 1, eventId: event.id })),
    [events, statusFilter],
  )

  const setStatus = (value: string) => {
    const next = new URLSearchParams(searchParams)
    if (value === 'all') {
      next.delete('status')
    } else {
      next.set('status', value)
    }
    setSearchParams(next)
  }

  // A site that can't read its programs leaves the column out, rather than a column of blanks.
  const programsReadable = events.some((event) => event.programCount !== null)

  const columns: ColumnDef<EventRow>[] = [
    {
      id: 'name',
      header: translate('Event'),
      cell: (event) => <span className="font-medium">{event.name}</span>,
    },
    {
      id: 'status',
      header: translate('Status'),
      headerAdornment: <HelpTooltip topic="event-status" />,
      cell: (event) => (
        <FilterLink filterKey="status" filterValue={event.status}>
          <span className={statusColors[event.status]}>{labels[event.status]}</span>
        </FilterLink>
      ),
    },
    {
      id: 'needs',
      header: translate('What it needs'),
      cell: (event) => (
        <span className="text-sm text-muted-foreground">
          {needsWords({ ...event, id: event.eventId }, translate)}
        </span>
      ),
    },
    ...(programsReadable
      ? [
          {
            id: 'programs',
            header: translate('Programs'),
            cell: (event: EventRow) => <span className="text-sm">{event.programCount ?? 0}</span>,
          },
        ]
      : []),
  ]

  const filterItems =
    statusFilter === 'all'
      ? []
      : [
          {
            key: 'status',
            label: translate('Status'),
            value: statusFilter,
            displayValue: labels[statusFilter],
            onRemove: () => setStatus('all'),
          },
        ]

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Events')}
          <HelpTooltip topic="what-is-event" side="right" />
        </h1>
        {ListActions && <ListActions />}
      </div>

      {ListNotice && <ListNotice />}

      <FilterContextBanner filters={filterItems} onClearAll={() => setStatus('all')} />

      {error && <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">{error}</div>}

      <div className="flex gap-2 mb-4 flex-wrap">
        <Select value={statusFilter} onValueChange={setStatus}>
          <SelectTrigger aria-label={translate('Filter by status')} className="w-[220px]">
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            {STATUSES.filter((status) => status !== 'archived' || events.some((event) => event.status === 'archived')).map((status) => (
              <SelectItem key={status} value={status}>
                {labels[status]}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <DataTable
        columns={columns}
        data={rows}
        isLoading={isLoading}
        emptyMessage={translate('No events found.')}
        getRowHref={(event) => eventPath(event.eventId)}
        getRowLabel={(event) => event.name}
      />
    </div>
  )
}
