import { useCallback, useEffect, useState } from 'react'
import { Download } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Checkbox,
  Label,
  LoadingSpinner,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { downloadAsJsonFile } from '@service/lib/download'
import {
  STANZA_LABELS,
  countExportSizes,
  exportRecipe,
  type ImportStanzaType,
} from '@service/api/recipes'

const EXPORTABLE_STANZAS: readonly ImportStanzaType[] = [
  'programs',
  'programGroups',
  'distributors',
  'collaborators',
  'tracking',
  'commerce',
  'notifications',
] as const

/**
 * Stanzas only some sites export, such as notifications, which only Siren
 * Cloud has. They are listed only when the server counts them.
 */
const COUNTED_ONLY: readonly ImportStanzaType[] = ['notifications'] as const

/**
 * Export tab — serialize the live Siren configuration as a recipe JSON.
 *
 * Shows per-stanza row counts up front so the user knows what they're about to
 * pull down (a 100k-collaborator export is a very different beast from a
 * three-program config). The generated file is downloaded via a blob URL —
 * no server-side file write, no round-trip through a temp directory.
 */
export function ExportTab() {
  const { translate } = useTranslation()
  const [sizes, setSizes] = useState<Partial<Record<ImportStanzaType, number>> | null>(null)
  const [selected, setSelected] = useState<Set<ImportStanzaType>>(
    new Set(EXPORTABLE_STANZAS)
  )
  const [isExporting, setIsExporting] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const loadSizes = useCallback(async () => {
    try {
      setError(null)
      const response = await countExportSizes()
      setSizes(response.sizes)
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Failed to count export sizes.'))
    }
  }, [translate])

  useEffect(() => {
    void loadSizes()
  }, [loadSizes])

  function toggle(type: ImportStanzaType) {
    const next = new Set(selected)
    if (next.has(type)) next.delete(type)
    else next.add(type)
    setSelected(next)
  }

  async function handleDownload() {
    if (selected.size === 0) return
    setIsExporting(true)
    setError(null)
    try {
      const response = await exportRecipe(Array.from(selected))
      downloadAsJsonFile(response.recipe, 'siren-export')
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Export failed.'))
    } finally {
      setIsExporting(false)
    }
  }

  const totalSelectedItems = Array.from(selected).reduce(
    (sum, type) => sum + (sizes?.[type] ?? 0),
    0
  )

  return (
    <Card>
      <CardHeader>
        <CardTitle>{translate('Export configuration')}</CardTitle>
        <CardDescription>
          {translate(
            'Save your current Siren setup as a recipe file. You can import it into another Siren site or account, or attach it to a support ticket.'
          )}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {error && (
          <div className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">
            {error}
          </div>
        )}

        {!sizes ? (
          <div className="flex items-center justify-center py-8">
            <LoadingSpinner label={translate('Counting…')} />
          </div>
        ) : (
          <ul className="space-y-2">
            {EXPORTABLE_STANZAS.filter((type) => !COUNTED_ONLY.includes(type) || type in sizes).map((type) => {
              const count = sizes[type] ?? 0
              const checked = selected.has(type)
              const disabled = count === 0
              return (
                <li
                  key={type}
                  className="flex items-center justify-between gap-3 rounded-md border px-3 py-2"
                >
                  <div className="flex items-center gap-3">
                    <Checkbox
                      id={`export-${type}`}
                      checked={checked}
                      disabled={disabled}
                      onCheckedChange={() => toggle(type)}
                    />
                    <Label htmlFor={`export-${type}`} className={disabled ? 'font-normal text-muted-foreground' : 'font-normal'}>
                      {translate(STANZA_LABELS[type])}
                    </Label>
                  </div>
                  <span className="text-sm text-muted-foreground">
                    {count.toLocaleString()}
                  </span>
                </li>
              )
            })}
          </ul>
        )}

        <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
          <p className="text-sm text-muted-foreground">
            {translate(
              `Selected: ${totalSelectedItems.toLocaleString()} item${totalSelectedItems === 1 ? '' : 's'}`
            )}
          </p>
          <Button onClick={handleDownload} disabled={isExporting || selected.size === 0}>
            <Download className="mr-2 h-4 w-4" />
            {isExporting ? translate('Generating…') : translate('Download recipe JSON')}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}
