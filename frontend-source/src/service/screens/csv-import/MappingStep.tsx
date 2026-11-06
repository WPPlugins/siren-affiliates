import { Button, Input, Label, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { CsvRow } from './csv'
import { META, META_LABEL, SKIP, SKIP_LABEL, metaKeyFromHeader } from './mapping'
import type { ColumnMapping, ImportFieldDefinition } from './types'

/** The first value in a column that isn't empty, to show what it holds. */
function sampleOf(rows: CsvRow[], column: number): string {
  for (const row of rows) {
    const value = (row.cells[column] ?? '').trim()
    if (value !== '') return value
  }
  return ''
}

interface MappingStepProps {
  headers: string[]
  rows: CsvRow[]
  mapping: ColumnMapping[]
  onChange: (mapping: ColumnMapping[]) => void
  /** The fields this import type fills, without any this org can't use. */
  fields: ImportFieldDefinition[]
  /** Whether a column can be kept as a custom field. */
  customFields: boolean
  /** Whether the mapping came from the last import. */
  remembered: boolean
  onUseSuggestions: () => void
  /** What stops the merchant going on. */
  problems: string[]
  /** A line about these headers from the import type, such as columns Siren doesn't keep. */
  note?: string | null
}

/**
 * Every column of the file, with what it holds and the field it fills. Siren
 * guesses from the headers, and the merchant confirms each one.
 */
export function MappingStep({ headers, rows, mapping, onChange, fields, customFields, remembered, onUseSuggestions, problems, note }: MappingStepProps) {
  const { translate } = useTranslation()
  const options = [
    ...fields.map((field) => ({ value: field.id, label: field.label })),
    ...(customFields ? [{ value: META, label: META_LABEL }] : []),
    { value: SKIP, label: SKIP_LABEL },
  ]
  const listNames = fields.filter((field) => field.multi).map((field) => field.label.toLowerCase())
  const lists = listNames.length > 1 ? `${listNames.slice(0, -1).join(', ')} and ${listNames[listNames.length - 1]}` : (listNames[0] ?? '')
  const listsSentence = lists.charAt(0).toUpperCase() + lists.slice(1)

  const setColumn = (index: number, next: ColumnMapping) => onChange(mapping.map((each, at) => (at === index ? next : each)))

  return (
    <div className="space-y-4">
      {remembered && (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-muted/40 px-3 py-2 text-sm" role="status">
          <span>{translate('Using your last mapping.')}</span>
          <Button variant="link" size="sm" className="h-auto p-0" onClick={onUseSuggestions}>
            {translate('Use suggestions instead')}
          </Button>
        </div>
      )}

      {note && (
        <p className="rounded-md border bg-muted/40 px-3 py-2 text-sm" role="note">
          {translate(note)}
        </p>
      )}

      <ul className="divide-y rounded-md border" aria-label={translate('Columns in your file')}>
        {headers.map((header, index) => {
          const current = mapping[index] ?? { field: SKIP }
          const sample = sampleOf(rows, index)
          const selectId = `import-column-${index}`
          return (
            <li key={`${index}-${header}`} className="grid gap-3 p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,14rem)] sm:items-start">
              <div className="min-w-0">
                <Label htmlFor={selectId} className="break-words font-medium">
                  {header}
                </Label>
                <p className="mt-1 break-all text-sm text-muted-foreground">
                  {sample === '' ? translate('Empty in every row') : sample}
                </p>
              </div>
              <div className="min-w-0 space-y-2">
                <Select
                  value={current.field}
                  onValueChange={(field) => {
                    setColumn(index, field === META ? { field, metaKey: current.metaKey ?? metaKeyFromHeader(header) } : { field })
                  }}
                >
                  <SelectTrigger id={selectId} aria-label={translate('Field for {header}').replace('{header}', header)}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {options.map((option) => (
                      <SelectItem key={option.value} value={option.value}>
                        {translate(option.label)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {current.field === META && (
                  <div className="space-y-1">
                    <Label htmlFor={`${selectId}-key`} className="text-xs text-muted-foreground">
                      {translate('Custom field name')}
                    </Label>
                    <Input
                      id={`${selectId}-key`}
                      value={current.metaKey ?? ''}
                      onChange={(e) => setColumn(index, { field: META, metaKey: e.target.value.trim() })}
                      spellCheck={false}
                      autoCapitalize="off"
                    />
                  </div>
                )}
              </div>
            </li>
          )
        })}
      </ul>

      {lists !== '' && (
        <p className="text-xs text-muted-foreground">
          {translate('{fields} can list several in one cell, separated by commas or semicolons.').replace('{fields}', listsSentence)}
        </p>
      )}
      {fields
        .filter((field) => field.hint)
        .map((field) => (
          <p key={field.id} className="text-xs text-muted-foreground">
            {translate(field.hint ?? '')}
          </p>
        ))}

      {problems.length > 0 && (
        <ul aria-live="polite" className="space-y-1 rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
          {problems.map((problem) => (
            <li key={problem}>{translate(problem)}</li>
          ))}
        </ul>
      )}
    </div>
  )
}
