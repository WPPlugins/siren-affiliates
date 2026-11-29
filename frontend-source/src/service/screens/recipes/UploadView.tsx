import { useRef, useState } from 'react'
import { Upload, FileJson } from 'lucide-react'
import type { RecipeData } from '@service/api/recipes'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { recipeContents } from '@service/screens/enrollers/recipeEnrollers'
import { csvProblemMessage, parseCsv, type LoadedFile } from '../csv-import'

function readFileAsText(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onerror = () => reject(reader.error ?? new Error('FileReader error'))
    reader.onload = () => resolve(String(reader.result ?? ''))
    reader.readAsText(file)
  })
}

/**
 * Upload entry point for the recipe importer. Accepts a JSON file from the
 * user's filesystem (via drag-drop or file picker), parses it client-side, and
 * forwards the decoded recipe to the store.
 *
 * A CSV file goes to the shared CSV import instead: a file named .csv, or
 * one that isn't JSON but reads as CSV.
 */
export function UploadView({
  onRecipeLoaded,
  onCsvLoaded,
}: {
  onRecipeLoaded: (recipe: RecipeData) => void
  /** A CSV file, read and parsed. Without it the view takes JSON only. */
  onCsvLoaded?: (file: LoadedFile) => void
}) {
  const { translate } = useTranslation()
  const inputRef = useRef<HTMLInputElement>(null)
  const [isDragOver, setIsDragOver] = useState(false)
  const [parseError, setParseError] = useState<string | null>(null)

  const handleFile = async (file: File) => {
    setParseError(null)

    let text: string
    try {
      text = await readFileAsText(file)
    } catch {
      setParseError(translate('Could not read that file.'))
      return
    }

    const named = file.name.toLowerCase()
    const csvByName = /\.(csv|tsv|txt)$/.test(named)
    if (onCsvLoaded && csvByName) {
      loadCsv(file.name, text)
      return
    }

    let recipe: RecipeData
    try {
      recipe = JSON.parse(text) as RecipeData
    } catch (err) {
      // Text that isn't JSON but reads as CSV goes to the CSV import.
      const asCsv = onCsvLoaded && !named.endsWith('.json') ? parseCsv(text) : null
      if (asCsv?.ok) {
        onCsvLoaded?.({ name: file.name, text, csv: asCsv.csv })
        return
      }
      const detail = err instanceof Error ? err.message : translate('Unknown parse error.')
      setParseError(translate(`That file is not valid JSON: ${detail}`))
      return
    }

    onRecipeLoaded(recipe)
  }

  const loadCsv = (name: string, text: string) => {
    const parsed = parseCsv(text)
    if (!parsed.ok) {
      setParseError(translate(csvProblemMessage(parsed.problem, parsed.rowCount)))
      return
    }
    onCsvLoaded?.({ name, text, csv: parsed.csv })
  }

  const handleDrop = (e: React.DragEvent<HTMLDivElement>) => {
    e.preventDefault()
    setIsDragOver(false)
    const file = e.dataTransfer.files[0]
    if (file) {
      void handleFile(file)
    }
  }

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0]
    if (file) {
      void handleFile(file)
    }
    // Clear the value so selecting the same file again re-fires the change event.
    e.target.value = ''
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>{translate('Import Recipe')}</CardTitle>
        <CardDescription>
          {translate(
            'Upload a recipe file to preview what it will create before applying it.'
          )}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <div
          role="button"
          tabIndex={0}
          aria-label={translate('Upload recipe file')}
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
          onDrop={handleDrop}
          className={[
            'flex flex-col items-center justify-center gap-3 rounded-lg border-2 border-dashed px-6 py-12 text-center cursor-pointer transition-colors',
            'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
            isDragOver
              ? 'border-primary bg-primary/5'
              : 'border-muted-foreground/25 hover:border-muted-foreground/50',
          ].join(' ')}
        >
          <Upload className="h-10 w-10 text-muted-foreground" aria-hidden="true" />
          <div className="space-y-1">
            <p className="text-sm font-medium">
              {onCsvLoaded ? translate('Drop a recipe JSON or a CSV file here, or click to browse') : translate('Drop a recipe JSON file here, or click to browse')}
            </p>
          </div>
          <input
            ref={inputRef}
            type="file"
            accept={onCsvLoaded ? '.json,application/json,.csv,text/csv,.tsv,.txt' : '.json,application/json'}
            className="hidden"
            onChange={handleChange}
            data-testid="recipe-upload-input"
          />
        </div>

        {parseError && (
          <div className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
            {parseError}
          </div>
        )}

        <div className="flex items-center gap-2 text-xs text-muted-foreground">
          <FileJson className="h-4 w-4" aria-hidden="true" />
          <span>
            {recipeContents(translate)
              ?? translate('Recipes are JSON files that declare programs, program groups, distributors, collaborators, and mappings.')}
          </span>
        </div>

        <div>
          <Button variant="outline" size="sm" onClick={() => inputRef.current?.click()}>
            {translate('Choose file')}
          </Button>
        </div>

        {onCsvLoaded && (
          <p className="text-sm text-muted-foreground">
            {translate('A CSV file from a spreadsheet or another platform works too. Siren asks what it holds and helps you match its columns.')}
          </p>
        )}
      </CardContent>
    </Card>
  )
}
