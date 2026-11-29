import { Permitted } from '@service/components/permissions'
import { useEffect } from 'react'
import { useLocation, useParams } from 'react-router-dom'
import { CheckCircle2, AlertTriangle } from 'lucide-react'
import { Link } from '@service/components/Link'
import type { ImportJobSnapshot, ImportLinkedRecord, ImportStanzaType } from '@service/api/recipes'
import { STANZA_LABELS } from '@service/api/recipes'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { fill, useTranslation } from '@service/i18n'
import { useImportJobPolling } from '@service/hooks/useImportJobPolling'
import { ProgressView } from './ProgressView'
import { entriesNotImported } from '@service/screens/enrollers/recipeEnrollers'
import { ImportResultsMore } from '@service/screens/enrollers/RecipeEnrollerResults'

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
  // The import wizard passes the recipe's name along, since the job doesn't carry it.
  const location = useLocation()
  const recipeName = (location.state as { recipeName?: unknown } | null)?.recipeName
  const named = typeof recipeName === 'string' && recipeName !== '' ? recipeName : undefined

  const { snapshot, error } = useImportJobPolling(jobId)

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
        answerRefused={snapshot.failureKind === 'variableAnswers'}
      />
    )
  }

  if (snapshot.status === 'complete') {
    return <CompleteView snapshot={snapshot} recipeName={named} />
  }

  return (
    <div className="space-y-4">
      <ProgressView snapshot={snapshot} recipeName={named} />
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

/**
 * Where each kind of created record opens, and the list the result's main
 * button goes to. Program groups and distributors open only where the plan
 * ships them, so the free plugin carries no paid route. A record with no
 * route shows its name as plain text.
 */
const ENTITY_ROUTES: Partial<Record<ImportStanzaType, string>> = {
  programs: '/programs',
  ...(import.meta.env.FEATURE_PROGRAM_GROUPS ? { programGroups: '/program-groups' } : {}),
  ...(import.meta.env.FEATURE_DISTRIBUTORS ? { distributors: '/distributors' } : {}),
  collaborators: '/collaborators',
}

/** Where a linked record's edit screen lives, by its variable type. */
const LINKED_ROUTES: Partial<Record<ImportLinkedRecord['type'], string>> = {
  program: '/programs',
  ...(import.meta.env.FEATURE_PROGRAM_GROUPS ? { programGroup: '/program-groups' } : {}),
}

/**
 * The result's "Linked to" list: one row per record a recipe variable named,
 * such as "Dealer program: Creator Program", the record's name linking to its
 * edit screen. Nothing shows for an import without variables.
 */
function LinkedRecords({ records }: { records: ImportLinkedRecord[] }) {
  const { translate } = useTranslation()
  if (records.length === 0) return null
  return (
    <section aria-labelledby="import-linked-to" className="rounded-md border">
      <h3 id="import-linked-to" className="border-b bg-muted/50 px-4 py-2 text-sm font-medium">
        {translate('Linked to')}
      </h3>
      <ul className="divide-y text-sm">
        {records.map((record) => (
          <li key={record.key} className="px-4 py-2">
            {record.name}:{' '}
            {LINKED_ROUTES[record.type] ? (
              <Link to={`${LINKED_ROUTES[record.type]}/${record.id}`} className="font-medium text-primary underline-offset-2 hover:underline">
                {record.recordName}
              </Link>
            ) : (
              <span className="font-medium">{record.recordName}</span>
            )}
          </li>
        ))}
      </ul>
    </section>
  )
}

/** The result's main button for the first kind of record the import made. */
function goToLabel(type: ImportStanzaType | undefined, translate: (text: string) => string): string {
  if (type === 'programGroups') return translate('Go to program groups')
  if (type === 'distributors') return translate('Go to distributors')
  if (type === 'collaborators') return translate('Go to collaborators')
  return translate('Go to programs')
}

function CompleteView({ snapshot, recipeName }: { snapshot: ImportJobSnapshot; recipeName?: string }) {
  const { translate, translatePlural } = useTranslation()
  const created = snapshot.created
  const processed = snapshot.perStanzaProcessed
  // Some entries count as handled, so progress reaches its total, without
  // being imported, such as one a paid edition's section did not set up.
  const total = Math.max(0, snapshot.processedItems - entriesNotImported(snapshot))

  const rows = STANZA_DISPLAY_ORDER.map((type) => ({
    type,
    label: translate(STANZA_LABELS[type]),
    count: processed[type] ?? 0,
    entities: entitiesForStanza(created, type),
  })).filter((row) => row.count > 0)
  // The main button goes to the list of the first kind of record the import made.
  const firstCreated = rows.find((row) => row.entities.length > 0 && ENTITY_ROUTES[row.type] !== undefined)?.type

  return (
    <Card>
      <CardHeader>
        <div className="flex items-center gap-3">
          <CheckCircle2 className="h-6 w-6 text-green-600 dark:text-green-400 shrink-0" />
          <CardTitle>{recipeName ? fill(translate('{name} is imported'), { name: recipeName }) : translate('Your recipe is imported')}</CardTitle>
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        <p className="text-sm text-muted-foreground">
          {fill(translatePlural('Siren created {count} record.', 'Siren created {count} records.', total), { count: total.toLocaleString() })}
        </p>

        {rows.map((row) => {
          const hasEntities = ENTITY_STANZAS.includes(row.type) && row.entities.length > 0
          const samples = row.entities.slice(0, COMPLETE_SAMPLE_SIZE)
          const overflow = row.entities.length - samples.length
          return (
            <div key={row.type} className="rounded-md border">
              {/* "Siren created 1 record." already gives the count, so the kind stands alone. */}
              <div className="border-b bg-muted/50 px-4 py-2 text-sm">
                <span className="font-medium">{row.label}</span>
              </div>
              {hasEntities ? (
                <>
                  <ul className="divide-y text-sm">
                    {samples.map((entity) => (
                      <li
                        key={`${row.type}-${entity.id}`}
                        className="flex items-center justify-between px-4 py-2"
                      >
                        {ENTITY_ROUTES[row.type] ? (
                          <Link to={`${ENTITY_ROUTES[row.type]}/${entity.id}`} className="font-medium text-primary underline-offset-2 hover:underline">
                            {entity.name}
                          </Link>
                        ) : (
                          <span>{entity.name}</span>
                        )}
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
                  {translate('Settings updated.')}
                </p>
              )}
            </div>
          )
        })}

        <ImportResultsMore snapshot={snapshot} />
        <LinkedRecords records={snapshot.linkedRecords ?? []} />

        <div className="flex gap-3">
          <Button asChild>
            <Link to={(firstCreated && ENTITY_ROUTES[firstCreated]) ?? '/programs'}>{goToLabel(firstCreated, translate)}</Link>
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

/**
 * A failed import. When a record chosen for the recipe was gone by the time
 * the import ran (`failureKind` 'variableAnswers'), nothing was created, so
 * it tells the person to import the recipe again and choose another program.
 */
function ErrorView({ message, jobId, answerRefused = false }: { message: string; jobId: string; answerRefused?: boolean }) {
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
        {answerRefused && <p className="text-sm">{translate('Import the recipe again to choose another program.')}</p>}
        <p className="text-xs text-muted-foreground font-mono">Job: {jobId}</p>
        <div className="flex flex-wrap gap-3">
          <Permitted requires={{ action: 'create', target: 'recipe_access' }}>
            <Button asChild>
              <Link to="/import">{answerRefused ? translate('Import the recipe again') : translate('Start a new import')}</Link>
            </Button>
          </Permitted>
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
