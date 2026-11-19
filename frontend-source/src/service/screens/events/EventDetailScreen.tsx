import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft } from 'lucide-react'
import type { Program } from '@core/types/program'
import type { TriggerEventDetail, TriggerEventRoute } from '@core/types/trigger-event'
import { distributorsApi } from '@service/api/distributors'
import { programsApi } from '@service/api/programs'
import { triggerEventsApi } from '@service/api/trigger-events'
import { CardColumns } from '@service/components/CardColumns'
import { EventChart } from '@service/components/event-chart'
import { Link } from '@service/components/Link'
import { PlanUpgradeNotice } from '@service/components/plan-upgrade-notice'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { CodeBlock } from '@service/components/ui/code-block'
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'
import { fill, namesList } from '@service/i18n/text'
import { EventActivity } from './EventActivity'
import { editionName, needSentence, needsWords, statusColors, statusLabels } from './labels'
import { cloudSamples, proSample } from './triggerSamples'

type Translate = (text: string) => string

/** More than a person reads on one screen. A longer list says where it stopped. */
const PER_LIST = 100

interface LinkedRecord {
  id: number
  name: string
  status: string
}

function statusWords(status: string, translate: Translate): string {
  switch (status) {
    case 'active':
      return translate('Active')
    case 'inactive':
      return translate('Inactive')
    case 'draft':
      return translate('Draft')
    default:
      return status
  }
}

function RecordList({ records, to, empty, more }: { records: LinkedRecord[]; to: (id: number) => string; empty: string; more: string | null }) {
  const { translate } = useTranslation()

  if (records.length === 0) {
    return <p className="text-sm text-muted-foreground">{empty}</p>
  }

  return (
    <>
      <ul className="divide-y">
        {records.map((record) => (
          <li key={record.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2 text-sm">
            <Link to={to(record.id)} className="text-primary hover:underline [overflow-wrap:anywhere]">
              {record.name}
            </Link>
            <span className="text-muted-foreground">{statusWords(record.status, translate)}</span>
          </li>
        ))}
      </ul>
      {more && <p className="mt-2 text-sm text-muted-foreground">{more}</p>}
    </>
  )
}

/** The programs that use this event, as links. A site that can't read them says so in a line. */
function EventPrograms({ eventId, readable }: { eventId: string; readable: boolean }) {
  const { translate } = useTranslation()
  const [state, setState] = useState<{ status: 'loading' } | { status: 'failed' } | { status: 'ready'; programs: Program[]; total: number }>({ status: 'loading' })

  useEffect(() => {
    if (!readable) return

    let cancelled = false
    setState({ status: 'loading' })

    programsApi
      .list({ engagementType: eventId, number: PER_LIST, status: 'active,inactive,draft', orderBy: 'name', order: 'asc' })
      .then((response) => {
        if (!cancelled) setState({ status: 'ready', programs: response.items, total: response.total })
      })
      .catch(() => {
        if (!cancelled) setState({ status: 'failed' })
      })

    return () => {
      cancelled = true
    }
  }, [eventId, readable])

  if (!readable || state.status === 'failed') {
    return <p className="text-sm text-muted-foreground">{translate('Programs can’t be read from here.')}</p>
  }

  if (state.status === 'loading') {
    return <LoadingSpinner />
  }

  return (
    <RecordList
      records={state.programs.map((program) => ({ id: program.id, name: program.name, status: program.status }))}
      to={(id) => `/programs/${id}/view`}
      empty={translate('No program uses this event yet.')}
      more={state.total > state.programs.length ? fill(translate('Showing the first {count} of {total}.'), { count: state.programs.length, total: state.total }) : null}
    />
  )
}

/** The distributors that credit this event, where the edition has them. */
function EventDistributors({ eventId }: { eventId: string }) {
  const { translate } = useTranslation()
  const [state, setState] = useState<{ status: 'loading' } | { status: 'failed' } | { status: 'ready'; records: LinkedRecord[]; total: number }>({ status: 'loading' })

  useEffect(() => {
    if (!import.meta.env.FEATURE_DISTRIBUTORS) return

    let cancelled = false
    setState({ status: 'loading' })

    distributorsApi
      .list({ metricType: eventId, number: PER_LIST, status: 'active,inactive' })
      .then((response) => {
        if (!cancelled) setState({ status: 'ready', records: response.items.map((row) => ({ id: row.id, name: row.name, status: row.status })), total: response.total })
      })
      .catch(() => {
        if (!cancelled) setState({ status: 'failed' })
      })

    return () => {
      cancelled = true
    }
  }, [eventId])

  if (state.status === 'failed') {
    return <p className="text-sm text-muted-foreground">{translate('Distributors can’t be read from here.')}</p>
  }

  if (state.status === 'loading') {
    return <LoadingSpinner />
  }

  return (
    <RecordList
      records={state.records}
      to={(id) => `/distributors/${id}/view`}
      empty={translate('No distributor uses this event yet.')}
      more={state.total > state.records.length ? fill(translate('Showing the first {count} of {total}.'), { count: state.records.length, total: state.total }) : null}
    />
  )
}

/** The integrations that work with this event, and what a merchant can do about the rest. */
function EventIntegrationsCard({ event }: { event: TriggerEventDetail }) {
  const { translate } = useTranslation()
  const { isWordPress, extensions } = usePlatform()
  const CloudDirectory = extensions.eventIntegrations

  return (
    <Card data-testid="event-integrations">
      <CardHeader>
        <CardTitle className="text-base">{translate('Integrations that work with this event')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        {event.fromPlugin ? (
          <p className="text-sm text-muted-foreground">{translate('A plugin added this event, so Siren can’t say which integrations work with it.')}</p>
        ) : event.integrations.length === 0 ? (
          <p className="text-sm text-muted-foreground">{translate('This event needs no integration.')}</p>
        ) : CloudDirectory ? (
          <CloudDirectory integrations={event.integrations} />
        ) : (
          <>
            <ul className="divide-y">
              {event.integrations.map((integration) => (
                <li key={integration.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2 text-sm">
                  <span className="font-medium">{integration.name}</span>
                  <span className="text-muted-foreground">
                    {integration.active ? translate('Active on this site') : translate('Not active on this site')}
                  </span>
                </li>
              ))}
            </ul>
            {isWordPress && event.integrations.some((integration) => !integration.active) && (
              <p className="text-sm text-muted-foreground">
                {translate('These are WordPress plugins, so Siren has no screen of its own for adding them. Add one from WordPress, on the Plugins screen.')}{' '}
                <a href="plugins.php" className="text-primary hover:underline">
                  {translate('Open Plugins')}
                </a>
              </p>
            )}
          </>
        )}
      </CardContent>
    </Card>
  )
}

function RouteCode({ route, isWordPress }: { route: TriggerEventRoute; isWordPress: boolean }) {
  // The samples stay out of every edition that can't use them.
  if (!import.meta.env.FEATURE_EVENT_INGESTION || route.kind === 'setup' || !route.payload) {
    return null
  }

  if (isWordPress) {
    const sample = proSample(route, window.location.origin)
    return <CodeBlock code={sample.code} language={sample.language} wrap />
  }

  return <CodeBlock tabs={cloudSamples(route)} wrap />
}

/** How to trigger the event. Only what's real, each labeled with where it works. */
function HowToTriggerCard({ event }: { event: TriggerEventDetail }) {
  const { translate } = useTranslation()
  const { isWordPress, extensions } = usePlatform()
  const RouteNote = extensions.eventRouteNote
  const here = event.routes.filter((route) => route.availableHere)
  const elsewhere = event.routes.filter((route) => !route.availableHere)

  const worksOn = (route: TriggerEventRoute) =>
    fill(translate('Works on {editions}'), { editions: namesList(route.editions.map(editionName), translate) })

  return (
    <Card data-testid="event-how-to-trigger">
      <CardHeader>
        <CardTitle className="text-base">{translate('How to trigger it')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-6">
        <p className="text-sm">
          {event.howItHappens ?? translate('A plugin added this event, so Siren can’t say how it’s triggered.')}
        </p>

        {here.map((route) => (
          <div key={route.key} className="space-y-2 min-w-0" data-testid="event-route">
            <p className="text-sm font-medium">{route.label}</p>
            <p className="text-xs text-muted-foreground">{worksOn(route)}</p>
            <p className="text-sm text-muted-foreground">{route.summary}</p>
            <RouteCode route={route} isWordPress={isWordPress} />
            {RouteNote && route.kind === 'ingest' && <RouteNote route={route} />}
          </div>
        ))}

        {elsewhere.length > 0 && (
          <ul className="space-y-1" data-testid="event-routes-elsewhere">
            {elsewhere.map((route) => (
              <li key={route.key} className="text-sm text-muted-foreground">
                {route.label}. {worksOn(route)}.
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  )
}

/** What this setup is missing, in place of a chart it has nothing to draw for. */
function WhatWouldMakeItWork({ event }: { event: TriggerEventDetail }) {
  const { translate } = useTranslation()
  const need = needSentence(event, translate)

  return (
    <Card data-testid="event-what-would-make-it-work">
      <CardHeader>
        <CardTitle className="text-base">{translate('What would make it work')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        {event.needsEdition && (
          <>
            <p className="text-sm">
              {fill(translate('This event comes with the {edition} edition of Siren.'), { edition: editionName(event.needsEdition) })}
            </p>
            {import.meta.env.FEATURE_EVENT_UPGRADE_PROMPT && <PlanUpgradeNotice feature={event.name} plan={event.needsEdition} />}
          </>
        )}
        {need && <p className="text-sm">{need}</p>}
      </CardContent>
    </Card>
  )
}

/** In place of the chart for one of the org's own events that was archived. */
function ArchivedNotice() {
  const { translate } = useTranslation()

  return (
    <Card data-testid="event-archived">
      <CardHeader>
        <CardTitle className="text-base">{translate('This event is archived')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-2">
        <p className="text-sm">{translate('Siren refuses new sends to its address, so it credits nobody now. Programs and distributors that use it keep it, and keep what it credited before.')}</p>
        <p className="text-sm text-muted-foreground">{translate('Programs and distributors can’t pick it any more.')}</p>
      </CardContent>
    </Card>
  )
}

/**
 * One event: its facts, then the chart or what it would take to have one, what
 * uses it, what produces it, and how to trigger it.
 */
export function EventDetailScreen() {
  const { translate } = useTranslation()
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress, planAllows, extensions } = usePlatform()
  const CustomActions = extensions.customEventActions
  const CustomSends = extensions.customEventSends
  const [event, setEvent] = useState<TriggerEventDetail | null>(null)
  const [isLoading, setIsLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [missing, setMissing] = useState(false)
  const [reloads, setReloads] = useState(0)

  useEffect(() => {
    if (!id) return

    let cancelled = false
    setIsLoading(true)
    setError(null)
    setMissing(false)
    setEvent(null)

    triggerEventsApi
      .get(id)
      .then((response) => {
        if (cancelled) return
        setEvent(response)
        setIsLoading(false)
      })
      .catch((err: unknown) => {
        if (cancelled) return
        if ((err as { status?: number })?.status === 404) {
          setMissing(true)
        } else {
          setError(err instanceof Error ? err.message : translate('Failed to fetch this event'))
        }
        setIsLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [id, translate, reloads])

  const back = !isWordPress && (
    <Button variant="outline" onClick={() => navigate('/events')}>
      <ArrowLeft className="h-4 w-4 mr-2" />
      {translate('Back to Events')}
    </Button>
  )

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  if (error) {
    return (
      <div className="max-w-2xl">
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">{error}</div>
        {back}
      </div>
    )
  }

  if (missing || !event) {
    return (
      <div className="max-w-2xl">
        <p className="text-muted-foreground mb-4">{translate('Event not found.')}</p>
        {back}
      </div>
    )
  }

  const labels = statusLabels(translate)
  const available = event.status === 'available'
  const archived = event.status === 'archived'
  const someStores = event.stores.length > 1
  const custom = event.custom ?? null

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/events')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <h1 className="text-2xl font-semibold [overflow-wrap:anywhere]">{event.name}</h1>
        <span className={statusColors[event.status]}>{labels[event.status]}</span>
        {custom && CustomActions && (
          <div className="ml-auto">
            <CustomActions event={event} onChanged={() => setReloads((count) => count + 1)} />
          </div>
        )}
      </div>

      <div className="grid grid-cols-1 gap-6 min-w-0">
        <Card data-testid="event-facts">
          <CardHeader>
            <CardTitle className="text-base">{translate('Event details')}</CardTitle>
            <CardDescription>{event.description}</CardDescription>
          </CardHeader>
          <CardContent>
            <dl className="grid gap-4 sm:grid-cols-3">
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Status')}</dt>
                <dd className="font-medium">{labels[event.status]}</dd>
              </div>
              {/* An event the org made itself has no plan of its own to show. */}
              {!event.fromPlugin && !custom && (
                <div>
                  <dt className="text-sm text-muted-foreground">{translate('Plan')}</dt>
                  <dd className="font-medium">
                    {event.plan
                      ? fill(translate('{edition} and up'), { edition: editionName(event.plan) })
                      : translate('Every Siren Cloud plan')}
                  </dd>
                </div>
              )}
              <div>
                <dt className="text-sm text-muted-foreground">{translate('What it needs')}</dt>
                <dd className="font-medium">{needsWords(event, translate)}</dd>
              </div>
              {custom && (
                <div className="sm:col-span-3 min-w-0" data-testid="event-address">
                  <dt className="text-sm text-muted-foreground">{translate('Address')}</dt>
                  <dd className="font-medium">
                    <code className="text-sm [overflow-wrap:anywhere]">POST {custom.address}</code>
                  </dd>
                </div>
              )}
              {someStores && (
                <div className="sm:col-span-3">
                  <dt className="text-sm text-muted-foreground">{translate('Stores')}</dt>
                  <dd className="text-sm">
                    <ul className="mt-1 space-y-1">
                      {event.stores.map((store) => (
                        <li key={store.id} className="flex flex-wrap justify-between gap-x-4">
                          <span className="font-medium [overflow-wrap:anywhere]">{store.name}</span>
                          <span className="text-muted-foreground">
                            {store.supplied ? translate('Runs an integration for this event') : translate('Runs no integration for this event')}
                          </span>
                        </li>
                      ))}
                    </ul>
                  </dd>
                </div>
              )}
            </dl>
          </CardContent>
        </Card>

        {/* The chart: second after the core facts. An event this setup can't trigger has none. */}
        {available ? (
          <EventChart subject={{ kind: 'event', type: event.id }} className="min-w-0" />
        ) : archived ? (
          <ArchivedNotice />
        ) : (
          <WhatWouldMakeItWork event={event} />
        )}

        <CardColumns>
          <Card data-testid="event-programs">
            <CardHeader>
              <CardTitle className="text-base">{translate('Programs using this event')}</CardTitle>
            </CardHeader>
            <CardContent>
              <EventPrograms eventId={event.id} readable={event.programCount !== null} />
            </CardContent>
          </Card>

          {/* The two short cards stack beside the longer programs list */}
          <div className="space-y-6">
            {import.meta.env.FEATURE_DISTRIBUTORS && planAllows('distributors') && event.programCount !== null && (
              <Card data-testid="event-distributors">
                <CardHeader>
                  <CardTitle className="text-base">{translate('Distributors using this event')}</CardTitle>
                </CardHeader>
                <CardContent>
                  <EventDistributors eventId={event.id} />
                </CardContent>
              </Card>
            )}

            {!custom && <EventIntegrationsCard event={event} />}
          </div>
        </CardColumns>

        {!archived && <HowToTriggerCard event={event} />}

        {(available || archived) && <EventActivity activityType={event.activityType} />}

        {custom && CustomSends && <CustomSends key={reloads} event={event} />}
      </div>

    </div>
  )
}
