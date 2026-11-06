import { useRef, useState } from 'react'
import { FileSpreadsheet, Upload } from 'lucide-react'
import { Button } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { csvProblemMessage, parseCsv, type ParsedCsv } from './csv'

/** A file read and parsed in the browser. */
export interface LoadedFile {
  name: string
  text: string
  csv: ParsedCsv
}

function readFileAsText(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onerror = () => reject(reader.error ?? new Error('FileReader error'))
    reader.onload = () => resolve(String(reader.result ?? ''))
    reader.readAsText(file)
  })
}

/**
 * Pick or drop a CSV file. It is read and checked here, in the browser, and
 * nothing reaches the server until the merchant confirms the import.
 */
export function UploadStep({ file, onLoaded }: { file: LoadedFile | null; onLoaded: (file: LoadedFile) => void }) {
  const { translate } = useTranslation()
  const inputRef = useRef<HTMLInputElement>(null)
  const [isDragOver, setIsDragOver] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const handleFile = async (picked: File) => {
    setError(null)
    if (!/\.(csv|txt|tsv)$/i.test(picked.name) && picked.type !== 'text/csv') {
      setError(translate('Choose a CSV file. Save a spreadsheet as CSV first, then pick that file.'))
      return
    }

    let text: string
    try {
      text = await readFileAsText(picked)
    } catch {
      setError(translate('Siren could not read that file. Try saving it again as CSV.'))
      return
    }

    const parsed = parseCsv(text)
    if (!parsed.ok) {
      setError(translate(csvProblemMessage(parsed.problem, parsed.rowCount)))
      return
    }

    onLoaded({ name: picked.name, text, csv: parsed.csv })
  }

  return (
    <div className="space-y-4">
      <div
        role="button"
        tabIndex={0}
        aria-label={translate('Choose a CSV file')}
        onClick={() => inputRef.current?.click()}
        onKeyDown={(e) => {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault()
            inputRef.current?.click()
          }
        }}
        onDragOver={(e) => {
          e.preventDefault()
          setIsDragOver(true)
        }}
        onDragLeave={() => setIsDragOver(false)}
        onDrop={(e) => {
          e.preventDefault()
          setIsDragOver(false)
          const dropped = e.dataTransfer.files[0]
          if (dropped) void handleFile(dropped)
        }}
        className={[
          'flex cursor-pointer flex-col items-center justify-center gap-3 rounded-lg border-2 border-dashed px-6 py-12 text-center transition-colors',
          'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
          isDragOver ? 'border-primary bg-primary/5' : 'border-muted-foreground/25 hover:border-muted-foreground/50',
        ].join(' ')}
      >
        <Upload className="h-10 w-10 text-muted-foreground" aria-hidden="true" />
        <div className="space-y-1">
          <p className="text-sm font-medium">{translate('Drop a CSV file here, or click to choose one')}</p>
          <p className="text-xs text-muted-foreground">
            {translate('Any spreadsheet saved as CSV works. You match its columns to Siren on the next screen.')}
          </p>
        </div>
        <input
          ref={inputRef}
          type="file"
          accept=".csv,text/csv,.txt,.tsv"
          className="hidden"
          onChange={(e) => {
            const picked = e.target.files?.[0]
            if (picked) void handleFile(picked)
            // Picking the same file again fires the change again.
            e.target.value = ''
          }}
          data-testid="csv-upload-input"
        />
      </div>

      {error && (
        <p role="alert" className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
          {error}
        </p>
      )}

      {file && !error && (
        <p className="flex items-center gap-2 text-sm" role="status">
          <FileSpreadsheet className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
          <span className="min-w-0 break-all">
            {translate('{name}: {rows} rows and {columns} columns.')
              .replace('{name}', file.name)
              .replace('{rows}', file.csv.rows.length.toLocaleString())
              .replace('{columns}', String(file.csv.headers.length))}
          </span>
        </p>
      )}

      <div>
        <Button variant="outline" size="sm" onClick={() => inputRef.current?.click()}>
          {file ? translate('Choose another file') : translate('Choose file')}
        </Button>
      </div>
    </div>
  )
}
