import { useEffect, useRef, useState } from 'react'
import { Link as RouterLink, useLocation, useNavigate } from 'react-router-dom'
import { AlertTriangle, ChevronDown, ChevronRight } from 'lucide-react'
import { Link } from '@service/components/Link'
import { useRecipeImportStore } from '@service/stores/recipes'
import type { ValidationError } from '@service/api/recipes'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { RecipePlanRefusal } from './RecipePlanRefusal'
import { featureName } from './featureName'
import { fill, useTranslation } from '@service/i18n'
import { UploadView } from './UploadView'
import { CsvImport, csvImportStepTitles, type LoadedFile } from '../csv-import'
import { CsvWizardScreen } from './import-wizard/CsvWizardScreen'
import { RecipeImportWizard } from './import-wizard'
import { useRecipeBySlug } from './RecipeDetailScreen'

/**
 * Recipe import screen — upload + preview + approve only.
 *
 * Entry points:
 *   1. `?recipe=<base64-json>` URL param — a Beacon or website handoff.
 *      Auto-previews on mount, bypassing upload. The preview always waits
 *      for the admin's click. Only a platform that runs a sandbox with no
 *      real organization behind it, such as the demo, passes
 *      `allowAutoApply`, and there `&apply=1` approves the preview on its
 *      own, so a "try it in the demo" link lands straight on the finished
 *      import. A link can never create programs in a live organization by
 *      itself.
 *   2. `?catalog=<slug>` — "Use this recipe" on a catalog recipe. The screen
 *      finds the entry in the catalog store, loading the catalog when it is
 *      idle, and the wizard opens on its Customize and add-ons steps. A slug
 *      the catalog no longer holds shows "Recipe not found".
 *   3. No token — the user uploads a JSON file via UploadView.
 *   4. A CSV file dropped on UploadView runs the shared CSV import, which
 *      asks what the file holds, maps its columns and builds a recipe that
 *      goes through the same preview and apply.
 *
 * Once the preview is back, the recipe import wizard takes over: a records
 * step when the recipe has variables, then Review with "Import recipe". It
 * stays on screen while the import starts, and a refused answer brings the
 * person back to its card.
 *
 * The screen reads `recipe` and `apply` from the router's address first,
 * since WordPress keeps the route in a MemoryRouter and the page's own
 * address then holds no `recipe`. It falls back to the page's address,
 * which the legacy `page=siren-recipe&recipe=` redirect still fills.
 *
 * On approve, the screen dispatches the apply task and navigates to
 * /import/imports/{jobId} (the detail screen) which owns the
 * progress / complete views. This keeps one canonical URL per job and lets
 * users navigate away without losing the running import.
 */
export function ImportRecipeScreen({
  payload: payloadProp,
  allowAutoApply = false,
}: {
  payload?: string | null
  /** Let `&apply=1` approve without a click. Only for a sandbox with no live organization. */
  allowAutoApply?: boolean
}) {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const location = useLocation()
  const routed = new URLSearchParams(location.search)
  const search = routed.has('recipe') || routed.has('catalog') ? routed : typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null
  const payload = payloadProp ?? search?.get('recipe') ?? null
  const catalog = payload === null ? (search?.get('catalog') ?? null) : null
  const catalogLookup = useRecipeBySlug(catalog)
  const autoApply = allowAutoApply && payload !== null && search?.get('apply') === '1'
  const autoApplied = useRef(false)
  const [csvFile, setCsvFile] = useState<LoadedFile | null>(null)

  const {
    step,
    preview,
    errors,
    errorMessage,
    failedAt,
    source,
    loadFromEncodedPayload,
    loadFromJson,
    loadFromCatalog,
    approve,
    reset,
  } = useRecipeImportStore()

  const catalogEntry = catalogLookup.recipe
  // Set once the person leaves, so the reset on the way out loads nothing again.
  const leaving = useRef(false)
  const catalogMissing = catalog !== null && (!catalogLookup.canBrowseRecipes || (catalogLookup.status === 'ready' && catalogEntry === null))

  // The recipe this address names. The store holds one recipe for every
  // entry point, so a recipe loaded for another address, or left behind by
  // a screen that closed without Cancel, is replaced here before anything
  // shows it. A plain /import holds only an upload made on it.
  const wanted = payload !== null ? `recipe:${payload}` : catalog !== null ? `catalog:${catalog}` : null
  useEffect(() => {
    if (leaving.current || source === wanted) return
    if (payload !== null) {
      void loadFromEncodedPayload(payload)
    } else if (catalogEntry && catalogEntry.slug === catalog) {
      void loadFromCatalog(catalogEntry)
    } else if (source !== null && (wanted !== null || source !== 'upload')) {
      reset()
    }
  }, [wanted, source, payload, catalog, catalogEntry, loadFromEncodedPayload, loadFromCatalog, reset])

  // Leaving the screen by any way, not only Cancel, lets the recipe go.
  useEffect(() => () => useRecipeImportStore.getState().reset(), [])

  const openImport = (snapshot: { jobId: string }) => {
    // The job doesn't carry the recipe's name, so the import's page gets it from here.
    const recipeName = useRecipeImportStore.getState().preview?.name
    leaving.current = true
    reset()
    navigate(`/import/imports/${snapshot.jobId}`, { state: recipeName ? { recipeName } : undefined })
  }

  const handleApprove = async () => {
    const snapshot = await approve()
    if (snapshot) openImport(snapshot)
  }

  // A recipe that asks for records never applies from a link: answers never
  // arrive in one, so the person always chooses and clicks.
  const asksForRecords = (preview?.variables?.length ?? 0) > 0

  useEffect(() => {
    if (autoApply && step === 'ready' && preview && !asksForRecords && !autoApplied.current) {
      autoApplied.current = true
      void handleApprove()
    }
    // handleApprove is recreated each render; the ref keeps this to one run.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [autoApply, step, preview])

  const handleCancel = () => {
    if (catalog) {
      leaving.current = true
      reset()
      navigate(`/recipes/browse/${catalog}`)
      return
    }
    if (payload) leaving.current = true
    reset()
    if (payload) {
      window.history.back()
    }
  }

  // Reloads what the address names, or goes back to the upload.
  const handleRetry = () => {
    if (payload) {
      void loadFromEncodedPayload(payload)
      return
    }
    reset()
  }

  const handleGoBack = handleCancel

  // While the wizard is on screen the page names the recipe, as the program wizard names its program.
  const wizardShown = (step === 'ready' || step === 'applying') && preview !== null
  // A CSV file runs in the same wizard frame, with its footer pinned the same way.
  const csvShown = step === 'idle' && !payload && catalog === null && csvFile !== null

  return (
    <div className={wizardShown || csvShown ? 'flex flex-col gap-6 md:min-h-[calc(100vh-3rem)]' : 'space-y-6'}>
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0 space-y-1">
          <h1 className="text-2xl font-semibold">{wizardShown ? fill(translate('Import {name}'), { name: preview.name }) : csvShown ? translate('Import a list') : translate('Import Recipe')}</h1>
          {wizardShown && preview.description ? <p className="text-sm text-muted-foreground">{preview.description}</p> : null}
        </div>
        <Button variant="outline" asChild>
          <Link to="/import/imports">{translate('View all imports')}</Link>
        </Button>
      </div>

      {step === 'idle' && catalog !== null && (catalogMissing ? (
        <Card className="mx-auto max-w-md">
          <CardHeader>
            <CardTitle>{translate('Recipe not found')}</CardTitle>
          </CardHeader>
          <CardContent>
            <Button asChild variant="outline">
              <RouterLink to="/recipes/browse">{translate('Back to recipes')}</RouterLink>
            </Button>
          </CardContent>
        </Card>
      ) : catalogLookup.status === 'error' ? (
        <div className="space-y-4">
          <p role="alert" className="rounded-md bg-destructive/10 p-4 text-destructive">
            {catalogLookup.error ?? translate('Could not load recipes')}
          </p>
          <Button onClick={catalogLookup.retry}>{translate('Try again')}</Button>
        </div>
      ) : (
        <LoadingView message={translate('Loading recipe…')} />
      ))}

      {csvShown && csvFile && (
        <CsvImport
          key={csvFile.name + csvFile.text.length}
          initialFile={csvFile}
          onExit={() => setCsvFile(null)}
          // The file is already read, so its steps start at what it holds.
          renderScreen={(screen) => (
            <CsvWizardScreen
              screen={screen}
              titles={csvImportStepTitles(screen.total, { asksFile: false, asksType: true }, translate)}
              onCancel={() => setCsvFile(null)}
            />
          )}
        />
      )}

      {step === 'idle' && !payload && catalog === null && !csvFile && <UploadView onRecipeLoaded={loadFromJson} onCsvLoaded={setCsvFile} />}

      {step === 'previewing' && (
        <LoadingView message={translate('Generating preview...')} />
      )}

      {/* Keyed to the recipe, so a new one never inherits the last one's values or add-ons. */}
      {wizardShown && <RecipeImportWizard key={source ?? ''} onImported={openImport} onCancel={handleCancel} />}

      {step === 'applying' && !preview && <LoadingView message={translate('Starting import…')} />}

      {step === 'error' && (
        <ErrorView
          refusedAtPreview={failedAt === 'preview' && errors.length > 0}
          errors={errors}
          errorMessage={errorMessage}
          onRetry={handleRetry}
          onGoBack={handleGoBack}
        />
      )}
    </div>
  )
}

function LoadingView({ message }: { message: string }) {
  return (
    <div className="flex items-center justify-center py-24">
      <LoadingSpinner label={message} />
    </div>
  )
}

/** A plan refusal as the server writes it, which also names the plan. */
type PlanError = ValidationError & { plan?: string | null }

function ErrorView({
  refusedAtPreview,
  errors,
  errorMessage,
  onRetry,
  onGoBack,
}: {
  /** The preview refused the recipe, so nothing was imported and trying again repeats the refusal. */
  refusedAtPreview: boolean
  errors: ValidationError[]
  errorMessage: string | null
  onRetry: () => void
  onGoBack: () => void
}) {
  const { translate } = useTranslation()
  const [detailsOpen, setDetailsOpen] = useState(false)

  const planErrors = (errors as PlanError[]).filter((e) => e.code === 'PLAN_UPGRADE_REQUIRED' && e.plan)
  const friendly = errors.filter((e) => e.humanMessage && !planErrors.includes(e))
  const generic = errors.filter((e) => !e.humanMessage && !planErrors.includes(e))
  const upgrades = planErrors.filter((e, i) => planErrors.findIndex((other) => other.plan === e.plan && other.capability === e.capability) === i)

  return (
    <Card>
      <CardHeader>
        <div className="flex items-center gap-3">
          <AlertTriangle className="h-6 w-6 text-destructive shrink-0" />
          <CardTitle>{refusedAtPreview ? translate("This recipe can't be imported") : translate('Import Failed')}</CardTitle>
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        {errorMessage && !refusedAtPreview && <p className="text-sm text-destructive">{errorMessage}</p>}

        {upgrades.map((err) => (
          <RecipePlanRefusal key={`${err.plan}-${err.capability}`} feature={featureName(err.capability, translate)} plan={err.plan as string} />
        ))}

        {friendly.length > 0 && (
          <ul className="space-y-3">
            {friendly.map((err, i) => (
              <li key={i} className="rounded-md border border-destructive/30 bg-destructive/5 p-4 text-sm">
                {err.humanMessage}
              </li>
            ))}
          </ul>
        )}

        {generic.length > 0 && friendly.length === 0 && upgrades.length === 0 && (
          <div className="rounded-md border border-destructive/30 bg-destructive/5 p-4 space-y-2 text-sm">
            {generic.map((err, i) => (
              <div key={i}>
                <span className="font-mono text-xs text-muted-foreground">{err.path}</span>
                <span className="mx-2">—</span>
                <span>{err.message}</span>
              </div>
            ))}
          </div>
        )}

        {errors.length > 0 && (friendly.length > 0 || generic.length > 0) && (
          <div className="rounded-md border text-sm">
            <button
              type="button"
              onClick={() => setDetailsOpen((o) => !o)}
              className="flex w-full items-center gap-2 px-3 py-2 text-left text-xs font-medium text-muted-foreground hover:bg-muted/50"
              aria-expanded={detailsOpen}
            >
              {detailsOpen ? (
                <ChevronDown className="h-3.5 w-3.5" aria-hidden="true" />
              ) : (
                <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
              )}
              {detailsOpen
                ? translate('Hide technical details')
                : translate('Show technical details')}
            </button>
            {detailsOpen && (
              <ul className="divide-y border-t">
                {errors.map((err, i) => (
                  <li key={i} className="px-3 py-2 text-xs">
                    <div className="font-mono text-muted-foreground">{err.path}</div>
                    <div className="mt-0.5">{err.message}</div>
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}

        <div className="flex gap-3 pt-2">
          {!refusedAtPreview && <Button onClick={onRetry}>{translate('Try Again')}</Button>}
          <Button variant="outline" onClick={onGoBack}>
            {translate('Go Back')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

