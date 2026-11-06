import { Download } from 'lucide-react'
import { Button, LoadingSpinner } from '@service/components/ui'
import type { ImportJobSnapshot } from '@service/api/recipes'
import { useTranslation } from '@service/i18n'
import { downloadText, isFinished, resultReason, resultsCsv, resultsFileName } from './results'
import { lineOfKey } from './rows'
import type { ImportTypeDefinition } from './types'

/** How many failed or skipped rows the screen lists. The file has them all. */
const LISTED = 50

interface ResultStepProps {
  snapshot: ImportJobSnapshot | null
  error: string | null
  /** Whether the emails wait for the owner to confirm their email address. */
  held: boolean
  /** The same import ran before, and this is its result. */
  alreadyApplied: boolean
  fileName: string
  definition: Pick<ImportTypeDefinition, 'nouns' | 'readResults' | 'labelField' | 'resultLabelHeader'>
}

/** Progress while the import runs, then what it did, with the results to download. */
export function ResultStep({ snapshot, error, held, alreadyApplied, fileName, definition }: ResultStepProps) {
  const { translate, translatePlural } = useTranslation()

  if (error && !isFinished(snapshot)) {
    return (
      <p role="alert" className="rounded-md bg-destructive/10 p-4 text-sm text-destructive">
        {error}
      </p>
    )
  }

  if (!snapshot || !isFinished(snapshot)) {
    const total = snapshot?.totalItems ?? 0
    const done = snapshot?.processedItems ?? 0
    const percent = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0
    return (
      <div className="space-y-4" data-testid="import-progress">
        <LoadingSpinner label={translate('Importing your {records}...').replace('{records}', definition.nouns.many)} />
        {total > 0 && (
          <div className="mx-auto max-w-md space-y-1">
            <div className="h-2 overflow-hidden rounded-full bg-muted" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={percent} aria-label={translate('Import progress')}>
              <div className="h-full bg-primary transition-all" style={{ width: `${percent}%` }} />
            </div>
            <p className="text-center text-xs text-muted-foreground">
              {translate('{done} of {total}').replace('{done}', done.toLocaleString()).replace('{total}', total.toLocaleString())}
            </p>
          </div>
        )}
        <p className="text-center text-sm text-muted-foreground">{translate('You can leave this page. The import keeps going.')}</p>
      </div>
    )
  }

  if (snapshot.status === 'failed') {
    return (
      <p role="alert" className="rounded-md bg-destructive/10 p-4 text-sm text-destructive">
        {snapshot.errorMessage || translate('The import stopped before it finished. Check your {records} before you try again.').replace('{records}', definition.nouns.many)}
      </p>
    )
  }

  const { results, summary } = definition.readResults(snapshot)
  const failed = results.filter((each) => each.outcome === 'failed')
  const skipped = results.filter((each) => each.outcome === 'skipped')
  const noted = results.filter((each) => each.outcome !== 'failed' && each.outcome !== 'skipped' && each.notes.length > 0)
  const tiles: Array<[string, number]> = [
    [translate('Added'), summary.added],
    [translate('Updated'), summary.updated],
    [translate('Skipped'), summary.skipped],
    [translate('Failed'), summary.failed],
  ]

  return (
    <div className="space-y-6" data-testid="import-result">
      {alreadyApplied && (
        <p className="rounded-md border bg-muted/40 p-3 text-sm" role="status">
          {translate('You already imported this file with the same choices. This is what that import did, so nobody was added twice.')}
        </p>
      )}

      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {tiles.map(([label, value]) => (
          <div key={label} className="rounded-md border p-4">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-2xl font-semibold">{value.toLocaleString()}</dd>
          </div>
        ))}
      </dl>

      {summary.emailed > 0 && (
        <p className="text-sm" role="status">
          {held
            ? translatePlural(
                '{n} email waits until you confirm your email address. It goes out on its own once you do.',
                '{n} emails wait until you confirm your email address. They go out on their own once you do.',
                summary.emailed
              ).replace('{n}', summary.emailed.toLocaleString())
            : translatePlural('{n} email is on its way.', '{n} emails are on their way.', summary.emailed).replace('{n}', summary.emailed.toLocaleString())}
        </p>
      )}

      {[
        { list: failed, title: translate('Rows that failed') },
        { list: skipped, title: translate('Rows Siren skipped') },
        { list: noted, title: translate('Imported with a note') },
      ]
        .filter(({ list }) => list.length > 0)
        .map(({ list, title }) => (
          <section key={title} className="space-y-2">
            <h3 className="text-base font-semibold">{title}</h3>
            <ul className="space-y-1 text-sm">
              {list.slice(0, LISTED).map((result) => (
                <li key={result.key} className="break-words">
                  <span className="font-medium">{translate('Row {n}').replace('{n}', String(lineOfKey(result.key) ?? result.key))}</span>
                  {result.label && <span className="text-muted-foreground"> {result.label}</span>}
                  {resultReason(result) && <span>: {resultReason(result)}</span>}
                </li>
              ))}
            </ul>
            {list.length > LISTED && (
              <p className="text-sm text-muted-foreground">
                {translate('And {n} more in the results file.').replace('{n}', (list.length - LISTED).toLocaleString())}
              </p>
            )}
          </section>
        ))}

      {results.length > 0 && (
        <Button variant="outline" onClick={() => downloadText(resultsFileName(fileName), resultsCsv(results, definition.resultLabelHeader ?? definition.labelField))}>
          <Download className="h-4 w-4" aria-hidden="true" />
          {translate('Download results')}
        </Button>
      )}
    </div>
  )
}
