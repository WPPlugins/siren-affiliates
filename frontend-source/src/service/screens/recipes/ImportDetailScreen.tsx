import { useEffect } from 'react'
import { useParams } from 'react-router-dom'
import { CheckCircle2, AlertTriangle } from 'lucide-react'
import { Link } from '@service/components/Link'
import type { ImportJobSnapshot, ImportStanzaType } from '@service/api/recipes'
import { STANZA_LABELS } from '@service/api/recipes'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { useImportJobPolling } from '@service/hooks/useImportJobPolling'
import { ProgressView } from './ProgressView'

const COMPLETE_SAMPLE_SIZE = 10

/**
 * Detail view for a single recipe import job.
 *
 * Reads the jobId from the URL (path param or ?job= query) and polls the
 * backend until the job terminates. Renders ProgressView while running and
 * a completion summary on success.
 */
export function ImportDetailScreen() {
  const { translate } = useTranslation()
  const params = useParams<{ jobId: string }>()
  const queryJobId =
    typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('job') : null
  const jobId = params.jobId ?? queryJobId ?? null

  const { snapshot, isLoading, error } = useImportJobPolling(jobId)

  // Strip ?job= once the job terminates so the URL doesn't carry it forever.
  useEffect(() => {
    if (snapshot?.status === 'complete' || snapshot?.status === 'failed') {
      const url = new URL(window.location.href)
      if (url.searchParams.has('job')) {
        url.searchParams.delete('job')
        window.history.replaceState({}, '', url.toString())
      }
    }
  }, [snapshot?.status])

  if (!jobId) {
    return <MissingJobView />
  }

  if (error) {
    return <ErrorView message={error} jobId={jobId} />
  }

  if (!snapshot) {
    return (
      <div className="flex items-center justify-center py-24">
        <LoadingSpinner label={translate('Loading import…')} />
      </div>
    )
  }

  if (snapshot.status === 'failed') {
    return (
      <ErrorView
        message={snapshot.errorMessage ?? translate('Recipe import failed.')}
        jobId={jobId}
      />
    )
  }

  if (snapshot.status === 'complete') {
    return <CompleteView snapshot={snapshot} />
  }

  return (
    <div className="space-y-4">
      <ProgressView snapshot={snapshot} />
      {isLoading && <div className="text-xs text-muted-foreground">{translate('Polling…')}</div>}
    </div>
  )
}

/**
 * Stanzas where the importer creates rows with IDs the user can reference
 * (programs, groups, distributors, collaborators). The complete view shows
 * sample entries plus overflow. Other stanzas (mappings, tracking, commerce)
 * exist in the import but don't produce user-visible entities — those render
 * as confirmation rows only.
 */
const ENTITY_STANZAS: readonly ImportStanzaType[] = [
  'programs',
  'programGroups',
  'distributors',
  'collaborators',
] as const

const STANZA_DISPLAY_ORDER: readonly ImportStanzaType[] = [
  'programs',
  'programGroups',
  'distributors',
  'collaborators',
  'mappings',
  'tracking',
  'commerce',
] as const

function CompleteView({ snapshot }: { snapshot: ImportJobSnapshot }) {
  const { translate } = useTranslation()
  const created = snapshot.created
  const processed = snapshot.perStanzaProcessed
  const total = snapshot.processedItems

  const rows = STANZA_DISPLAY_ORDER.map((type) => ({
    type,
    label: translate(STANZA_LABELS[type]),
    count: processed[type] ?? 0,
    entities: entitiesForStanza(created, type),
  })).filter((row) => row.count > 0)

  return (
    <Card>
      <CardHeader>
        <div className="flex items-center gap-3">
          <CheckCircle2 className="h-6 w-6 text-green-600 dark:text-green-400 shrink-0" />
          <CardTitle>{translate('Recipe Applied Successfully')}</CardTitle>
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        <p className="text-sm text-muted-foreground">
          {translate(
            `Imported ${total.toLocaleString()} item${total === 1 ? '' : 's'}.`
          )}
        </p>

        {rows.map((row) => {
          const hasEntities = ENTITY_STANZAS.includes(row.type) && row.entities.length > 0
          const samples = row.entities.slice(0, COMPLETE_SAMPLE_SIZE)
          const overflow = row.entities.length - samples.length
          return (
            <div key={row.type} className="rounded-md border">
              <div className="flex items-center justify-between border-b bg-muted/50 px-4 py-2 text-sm">
                <span className="font-medium">{row.label}</span>
                <span className="text-muted-foreground">
                  {row.count.toLocaleString()}
                </span>
              </div>
              {hasEntities ? (
                <>
                  <ul className="divide-y text-sm">
                    {samples.map((entity) => (
                      <li
                        key={`${row.type}-${entity.id}`}
                        className="flex items-center justify-between px-4 py-2"
                      >
                        <span>{entity.name}</span>
                        <span className="text-muted-foreground">#{entity.id}</span>
                      </li>
                    ))}
                  </ul>
                  {overflow > 0 && (
                    <div className="border-t px-4 py-2 text-xs text-muted-foreground">
                      {translate(`+ ${overflow.toLocaleString()} more created.`)}
                    </div>
                  )}
                </>
              ) : (
                <p className="px-4 py-2 text-xs text-muted-foreground">
                  {translate('Applied.')}
                </p>
              )}
            </div>
          )
        })}

        <div className="flex gap-3">
          <Button asChild>
            <Link to="/programs">{translate('Return to Programs')}</Link>
          </Button>
          <Button variant="outline" asChild>
            <Link to="/import/imports">{translate('View all imports')}</Link>
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

function entitiesForStanza(
  created: ImportJobSnapshot['created'],
  type: ImportStanzaType
): Array<{ id: number; name: string }> {
  switch (type) {
    case 'programs':
      return created.programs
    case 'programGroups':
      return created.programGroups
    case 'distributors':
      return created.distributors
    case 'collaborators':
      return created.collaborators ?? []
    default:
      return []
  }
}

function ErrorView({ message, jobId }: { message: string; jobId: string }) {
  const { translate } = useTranslation()
  return (
    <Card>
      <CardHeader>
        <div className="flex items-center gap-3">
          <AlertTriangle className="h-6 w-6 text-destructive shrink-0" />
          <CardTitle>{translate('Import Failed')}</CardTitle>
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        <p className="text-sm text-destructive">{message}</p>
        <p className="text-xs text-muted-foreground font-mono">Job: {jobId}</p>
        <div className="flex gap-3">
          <Button asChild>
            <Link to="/import">{translate('Start a new import')}</Link>
          </Button>
          <Button variant="outline" asChild>
            <Link to="/import/imports">{translate('View all imports')}</Link>
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

function MissingJobView() {
  const { translate } = useTranslation()
  return (
    <Card>
      <CardHeader>
        <CardTitle>{translate('No job specified')}</CardTitle>
      </CardHeader>
      <CardContent>
        <Button asChild>
          <Link to="/import/imports">{translate('View all imports')}</Link>
        </Button>
      </CardContent>
    </Card>
  )
}
