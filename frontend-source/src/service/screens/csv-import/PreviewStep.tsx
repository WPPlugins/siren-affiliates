import { useState, type ReactNode } from 'react'
import { AlertTriangle, Mail } from 'lucide-react'
import { Button, Input, LoadingSpinner } from '@service/components/ui'
import type { PreviewEntryMessage, PreviewInvitations } from '@service/api/recipes'
import { useTranslation } from '@service/i18n'
import type { CsvRow } from './csv'
import type { PreviewCounts } from './preview'
import { lineOfKey } from './rows'
import type { ImportTypeDefinition, RowProblem } from './types'

/** How many rows with errors show before "Show more". */
const ERROR_PAGE = 25
/** How many notices show before the rest are counted. */
const NOTICE_LIMIT = 20

interface PreviewStepProps {
  headers: string[]
  /** The rows as they stand, with fixes and without dropped rows, by line. */
  rows: Map<number, CsvRow>
  counts: PreviewCounts | null
  /** Problems by row key, in file order. */
  problems: Array<[string, RowProblem[]]>
  notices: Array<[string, PreviewEntryMessage[]]>
  loading: boolean
  error: string | null
  nouns: ImportTypeDefinition['nouns']
  /** The import type's names for the counts. */
  countLabels?: { added: string; existing: string }
  /** A control beside the count of records already in Siren, such as update or leave them. */
  existingChoice?: ReactNode
  /** The emails the import sends, when it sends any. */
  invitations: PreviewInvitations | null
  sendsEmail: boolean
  /** The column that names each row, such as the email address. */
  labelColumn: number | undefined
  onEdit: (line: number, column: number, value: string) => void
  onDrop: (line: number) => void
  onDropAll: () => void
  /**
   * A press of Import found rows to fix (packet B2b). Each row with an error,
   * and the email summary when it blocks the import, then wears the amber
   * needs state with its prompt, under the id the press takes the person to.
   */
  marked?: boolean
}

/** One cell to fix. It saves when the merchant leaves it or presses Enter. */
function CellEditor({ label, value, onCommit }: { label: string; value: string; onCommit: (value: string) => void }) {
  const [draft, setDraft] = useState(value)
  const commit = () => {
    if (draft !== value) onCommit(draft)
  }
  return (
    <Input
      aria-label={label}
      value={draft}
      onChange={(e) => setDraft(e.target.value)}
      onBlur={commit}
      onKeyDown={(e) => {
        if (e.key === 'Enter') {
          e.preventDefault()
          commit()
        }
      }}
      className="max-w-md"
    />
  )
}

function Count({ label, value, children }: { label: string; value: number | null; children?: React.ReactNode }) {
  return (
    <div className="space-y-2 rounded-md border p-4">
      <dt className="text-sm text-muted-foreground">{label}</dt>
      {/* A count of errors keeps the text colour too, since red on white reads under 4.5:1. */}
      <dd className="text-2xl font-semibold">
        {value === null ? '–' : value.toLocaleString()}
      </dd>
      {children}
    </div>
  )
}

/**
 * What the import will do, before it runs: how many people are new, how many
 * are already in Siren, and every row with a problem, each fixable in place
 * or droppable. Notices and the emails the import sends come after.
 */
export function PreviewStep({
  headers,
  rows,
  counts,
  problems,
  notices,
  loading,
  error,
  nouns,
  countLabels,
  existingChoice,
  invitations,
  sendsEmail,
  labelColumn,
  onEdit,
  onDrop,
  onDropAll,
  marked = false,
}: PreviewStepProps) {
  const { translate, translatePlural } = useTranslation()
  const [shown, setShown] = useState(ERROR_PAGE)
  const noticeCount = notices.reduce((sum, [, list]) => sum + list.length, 0)

  return (
    <div className="space-y-6">
      {error && (
        <p role="alert" className="rounded-md bg-destructive/10 p-4 text-sm text-destructive">
          {error}
        </p>
      )}

      <dl className="grid gap-3 sm:grid-cols-3">
        <Count
          label={countLabels ? translate(countLabels.added) : translate('New {rows} to add').replace('{rows}', nouns.rowMany)}
          value={loading && !counts ? null : counts?.added ?? 0}
        />
        <Count label={translate(countLabels?.existing ?? 'Already in Siren')} value={loading && !counts ? null : counts?.existing ?? 0}>
          {(counts?.existing ?? 0) > 0 && existingChoice}
        </Count>
        <Count label={translate('Rows with errors')} value={counts?.errors ?? 0} />
      </dl>

      {loading && (
        <LoadingSpinner size={32} label={translate('Checking your file with Siren...')} className="flex-row" />
      )}

      {problems.length > 0 && (
        <section aria-labelledby="importErrorsTitle" className="space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h3 id="importErrorsTitle" className="flex items-center gap-2 text-base font-semibold">
              <AlertTriangle className="h-4 w-4 text-destructive" aria-hidden="true" />
              {translatePlural('{n} row needs a fix', '{n} rows need a fix', problems.length).replace('{n}', problems.length.toLocaleString())}
            </h3>
            <Button variant="outline" size="sm" onClick={onDropAll}>
              {translate('Drop all rows with errors')}
            </Button>
          </div>
          <p className="text-sm text-muted-foreground">{translate('Fix a cell here, or drop the row to leave it out. Your file stays as it is.')}</p>
          <ul className="space-y-3">
            {problems.slice(0, shown).map(([key, rowProblems]) => {
              const line = lineOfKey(key) ?? 0
              const row = rows.get(line)
              const email = labelColumn === undefined ? '' : (row?.cells[labelColumn] ?? '').trim()
              const byColumn = new Map<number | undefined, RowProblem[]>()
              for (const problem of rowProblems) byColumn.set(problem.column, [...(byColumn.get(problem.column) ?? []), problem])
              return (
                <li
                  key={key}
                  id={`import-error-${key}`}
                  className={marked ? 'space-y-3 rounded-md border border-amber-300 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-950/30' : 'space-y-3 rounded-md border p-3'}
                  data-testid={`import-error-${key}`}
                  data-needs={marked ? 'true' : undefined}
                >
                  {marked && <p className="text-sm font-medium text-amber-800 dark:text-amber-300">{translate('Fix or drop this row')}</p>}
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="min-w-0 break-all text-sm">
                      <span className="font-medium">{translate('Row {n}').replace('{n}', String(line))}</span>
                      {email !== '' && <span className="text-muted-foreground"> {email}</span>}
                    </p>
                    <Button variant="ghost" size="sm" onClick={() => onDrop(line)} aria-label={translate('Drop row {n}').replace('{n}', String(line))}>
                      {translate('Drop row')}
                    </Button>
                  </div>
                  <ul className="space-y-3">
                    {[...byColumn.entries()].map(([column, list]) => (
                      <li key={column ?? 'none'} className="space-y-1">
                        {list.map((problem) => (
                          // A row's problem speaks in the prompt's amber, marked or not, since red reads under 4.5:1.
                          <p key={problem.message} className="break-words text-sm text-amber-800 dark:text-amber-300">
                            {column !== undefined && <span className="font-medium">{headers[column]}: </span>}
                            {problem.message}
                          </p>
                        ))}
                        {column !== undefined && row && (
                          <CellEditor
                            key={row.cells[column]}
                            label={translate('{column} on row {n}').replace('{column}', headers[column]).replace('{n}', String(line))}
                            value={row.cells[column] ?? ''}
                            onCommit={(value) => onEdit(line, column, value)}
                          />
                        )}
                      </li>
                    ))}
                  </ul>
                </li>
              )
            })}
          </ul>
          {problems.length > shown && (
            <Button variant="outline" size="sm" onClick={() => setShown((current) => current + ERROR_PAGE)}>
              {translate('Show more rows with errors')}
            </Button>
          )}
        </section>
      )}

      {noticeCount > 0 && (
        <section aria-labelledby="importNoticesTitle" className="space-y-2">
          <h3 id="importNoticesTitle" className="text-base font-semibold">
            {translate('Good to know')}
          </h3>
          <ul className="space-y-1 text-sm">
            {notices
              .flatMap(([key, list]) => list.map((notice) => ({ key, notice })))
              .slice(0, NOTICE_LIMIT)
              .map(({ key, notice }, index) => (
                <li key={`${key}-${index}`} className="break-words">
                  <span className="font-medium">{translate('Row {n}').replace('{n}', String(lineOfKey(key) ?? key))}:</span> {notice.message}
                </li>
              ))}
          </ul>
          {noticeCount > NOTICE_LIMIT && (
            <p className="text-sm text-muted-foreground">
              {translate('And {n} more. The results file lists them all.').replace('{n}', (noticeCount - NOTICE_LIMIT).toLocaleString())}
            </p>
          )}
        </section>
      )}

      {sendsEmail && invitations && (
        <section
          id="import-email-summary"
          className={marked && !invitations.available ? 'flex gap-3 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-700 dark:bg-amber-950/30' : 'flex gap-3 rounded-md border p-4 text-sm'}
          aria-label={translate('Emails')}
          data-testid="import-email-summary"
          data-needs={marked && !invitations.available ? 'true' : undefined}
        >
          <Mail className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
          <div className="space-y-1">
            {marked && !invitations.available && (
              <p className="font-medium text-amber-800 dark:text-amber-300">{translate('Turn off the invitation email')}</p>
            )}
            {!invitations.available ? (
              <p className={marked ? 'text-amber-800 dark:text-amber-300' : 'text-destructive'}>{translate('This site can’t send emails. Go back and add them without an email.')}</p>
            ) : invitations.count === 0 ? (
              <p>{translate('Nobody on this list gets an email. They already have an invitation or an account.')}</p>
            ) : (
              <p className="font-medium">
                {translatePlural('Siren will email {n} person.', 'Siren will email {n} people.', invitations.count).replace('{n}', invitations.count.toLocaleString())}
              </p>
            )}
            {invitations.available && invitations.held && invitations.count > 0 && (
              <p className="text-muted-foreground">
                {translate('Your email address isn’t confirmed yet, so these emails wait until you confirm it. They go out on their own once you do.')}
              </p>
            )}
          </div>
        </section>
      )}
    </div>
  )
}
