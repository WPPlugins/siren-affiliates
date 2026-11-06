import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { AlertTriangle, ChevronDown, ChevronRight } from 'lucide-react'
import { Link } from '@service/components/Link'
import { useRecipeImportStore } from '@service/stores/recipes'
import type { PreviewResult, ValidationError } from '@service/api/recipes'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { UploadView } from './UploadView'
import { CsvImport, type LoadedFile } from '../csv-import'
import { SectionCard } from './SectionCard'

/**
 * Recipe import screen — upload + preview + approve only.
 *
 * Entry points:
 *   1. `?recipe=<base64-json>` URL param — Beacon / UseRecipeModal handoff.
 *      Auto-previews on mount, bypassing upload. The preview always waits
 *      for the admin's click. Only a platform that runs a sandbox with no
 *      real organization behind it, such as the demo, passes
 *      `allowAutoApply`, and there `&apply=1` approves the preview on its
 *      own, so a "try it in the demo" link lands straight on the finished
 *      import. A link can never create programs in a live organization by
 *      itself.
 *   2. No token — the user uploads a JSON file via UploadView.
 *   3. A CSV file dropped on UploadView runs the shared CSV import, which
 *      asks what the file holds, maps its columns and builds a recipe that
 *      goes through the same preview and apply.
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
  const search = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null
  const payload = payloadProp ?? search?.get('recipe') ?? null
  const autoApply = allowAutoApply && payload !== null && search?.get('apply') === '1'
  const autoApplied = useRef(false)
  const [csvFile, setCsvFile] = useState<LoadedFile | null>(null)

  const {
    step,
    preview,
    errors,
    errorMessage,
    loadFromEncodedPayload,
    loadFromJson,
    approve,
    reset,
  } = useRecipeImportStore()

  useEffect(() => {
    if (payload && step === 'idle') {
      loadFromEncodedPayload(payload)
    }
  }, [payload, step, loadFromEncodedPayload])

  const handleApprove = async () => {
    const snapshot = await approve()
    if (snapshot) {
      reset()
      navigate(`/import/imports/${snapshot.jobId}`)
    }
  }

  useEffect(() => {
    if (autoApply && step === 'ready' && preview && !autoApplied.current) {
      autoApplied.current = true
      void handleApprove()
    }
    // handleApprove is recreated each render; the ref keeps this to one run.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [autoApply, step, preview])

  const handleCancel = () => {
    reset()
    if (payload) {
      window.history.back()
    }
  }

  const handleRetry = () => {
    reset()
    if (payload) {
      loadFromEncodedPayload(payload)
    }
  }

  const handleGoBack = () => {
    reset()
    if (payload) {
      window.history.back()
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <h1 className="text-2xl font-semibold">{translate('Import Recipe')}</h1>
        <Button variant="outline" asChild>
          <Link to="/import/imports">{translate('View all imports')}</Link>
        </Button>
      </div>

      {step === 'idle' && !payload && csvFile && <CsvImport key={csvFile.name + csvFile.text.length} initialFile={csvFile} onExit={() => setCsvFile(null)} />}

      {step === 'idle' && !payload && !csvFile && <UploadView onRecipeLoaded={loadFromJson} onCsvLoaded={setCsvFile} />}

      {step === 'previewing' && (
        <LoadingView message={translate('Generating preview...')} />
      )}

      {step === 'ready' && preview && (
        <ReadyView preview={preview} onApprove={handleApprove} onCancel={handleCancel} />
      )}

      {step === 'applying' && <LoadingView message={translate('Starting import…')} />}

      {step === 'error' && (
        <ErrorView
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

function ReadyView({
  preview,
  onApprove,
  onCancel,
}: {
  preview: PreviewResult['preview']
  onApprove: () => void
  onCancel: () => void
}) {
  const { translate } = useTranslation()
  const totalItems = preview.sections.reduce((sum, section) => sum + section.count, 0)

  return (
    <Card>
      <CardHeader>
        <CardTitle>{preview.name}</CardTitle>
        {preview.description && (
          <p className="text-sm text-muted-foreground mt-1.5">{preview.description}</p>
        )}
      </CardHeader>
      <CardContent className="space-y-4">
        {preview.sections.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {translate('This recipe does not declare any entities.')}
          </p>
        ) : (
          <>
            <p className="text-sm font-medium">
              {translate(
                `This recipe will import ${totalItems.toLocaleString()} item${totalItems === 1 ? '' : 's'} across ${preview.sections.length} section${preview.sections.length === 1 ? '' : 's'}:`
              )}
            </p>
            <div className="space-y-3">
              {preview.sections.map((section) => (
                <SectionCard key={section.type} section={section} />
              ))}
            </div>
          </>
        )}

        <div className="flex gap-3 pt-2">
          <Button onClick={onApprove}>{translate('Approve & Import')}</Button>
          <Button variant="outline" onClick={onCancel}>
            {translate('Cancel')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}

function ErrorView({
  errors,
  errorMessage,
  onRetry,
  onGoBack,
}: {
  errors: ValidationError[]
  errorMessage: string | null
  onRetry: () => void
  onGoBack: () => void
}) {
  const { translate } = useTranslation()
  const [detailsOpen, setDetailsOpen] = useState(false)

  const friendly = errors.filter((e) => e.humanMessage)
  const generic = errors.filter((e) => !e.humanMessage)

  return (
    <Card>
      <CardHeader>
        <div className="flex items-center gap-3">
          <AlertTriangle className="h-6 w-6 text-destructive shrink-0" />
          <CardTitle>{translate('Import Failed')}</CardTitle>
        </div>
      </CardHeader>
      <CardContent className="space-y-4">
        {errorMessage && <p className="text-sm text-destructive">{errorMessage}</p>}

        {friendly.length > 0 && (
          <ul className="space-y-3">
            {friendly.map((err, i) => (
              <li key={i} className="rounded-md border border-destructive/30 bg-destructive/5 p-4 text-sm">
                {err.humanMessage}
              </li>
            ))}
          </ul>
        )}

        {generic.length > 0 && friendly.length === 0 && (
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
          <Button onClick={onRetry}>{translate('Try Again')}</Button>
          <Button variant="outline" onClick={onGoBack}>
            {translate('Go Back')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}
