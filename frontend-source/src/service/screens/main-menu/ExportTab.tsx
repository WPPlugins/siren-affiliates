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
  type ExportSkippedEntry,
} from '@service/api/recipes'
import { enrollerExportSkipReasons, enrollerExportStanzas } from '@service/screens/enrollers/recipeEnrollers'

/** One stanza the tab offers, and whether it is listed only when the server counts it. */
interface ExportStanza {
  type: string
  label: string
  countedOnly: boolean
}

/**
 * What the tab offers, in order. A stanza only some sites or plans export
 * is listed only when the server counts it: notifications, which only Siren
 * Cloud has, and collaborator groups, condition sets and a paid edition's
 * own stanzas, which the server counts only where the edition ships them and
 * the plan has them.
 */
const EXPORTABLE_STANZAS: readonly ExportStanza[] = [
  { type: 'programs', label: STANZA_LABELS.programs, countedOnly: false },
  { type: 'programGroups', label: STANZA_LABELS.programGroups, countedOnly: false },
  { type: 'distributors', label: STANZA_LABELS.distributors, countedOnly: false },
  { type: 'collaboratorGroups', label: 'Collaborator groups', countedOnly: true },
  { type: 'collaborators', label: STANZA_LABELS.collaborators, countedOnly: false },
  { type: 'tracking', label: STANZA_LABELS.tracking, countedOnly: false },
  { type: 'commerce', label: STANZA_LABELS.commerce, countedOnly: false },
  { type: 'notifications', label: STANZA_LABELS.notifications, countedOnly: true },
  { type: 'conditionSets', label: 'Condition sets', countedOnly: true },
  ...enrollerExportStanzas().map((stanza) => ({ ...stanza, countedOnly: true })),
]

/** Why the export left a record out of the file, by the reason code the server gives. */
const SKIP_REASONS: Record<string, string> = {
  draft: 'It is a draft, and a recipe carries only programs that are live.',
  unreadable: 'Siren couldn\'t read all of it, so it stayed out rather than arrive incomplete.',
  records_left_out: 'It names a program, distributor or collaborator group this file leaves out.',
  archived: 'It is archived. Restore it to carry it in a recipe.',
  ...enrollerExportSkipReasons(),
}

/** A count sentence with its number written in. */
function fillCount(sentence: string, count: number): string {
  return sentence.replace('{count}', count.toLocaleString())
}

/** The stanzas the tab lists for these sizes. */
function offeredStanzas(sizes: Partial<Record<string, number>>): ExportStanza[] {
  return EXPORTABLE_STANZAS.filter((stanza) => !stanza.countedOnly || stanza.type in sizes)
}

/** The stanzas that hold one block of settings, which the sizes count as one item. */
const SETTINGS_STANZAS = new Set(['tracking', 'commerce'])

/**
 * How many items the file holds for the stanzas asked for: each record a
 * stanza carries, and one for a block of settings. Other stanzas the file
 * brings along, such as the currencies its programs pay in, aren't counted,
 * as the tab doesn't list them.
 */
function itemsInFile(recipe: object, types: string[]): number {
  return types.reduce((sum, type) => {
    const stanza: unknown = (recipe as Record<string, unknown>)[type]

    if (stanza === undefined || stanza === null || typeof stanza !== 'object') return sum
    if (SETTINGS_STANZAS.has(type)) return sum + 1

    return sum + Object.keys(stanza).length
  }, 0)
}

/** One record the export left out, with its stanza's label. */
interface LeftOut extends ExportSkippedEntry {
  stanza: string
}

/**
 * Export tab — serialize the live Siren configuration as a recipe JSON.
 *
 * Shows per-stanza row counts up front so the user knows what they're about to
 * pull down (a 100k-collaborator export is a very different beast from a
 * three-program config). The generated file is downloaded via a blob URL —
 * no server-side file write, no round-trip through a temp directory.
 */
export function ExportTab() {
  const { translate, translatePlural } = useTranslation()
  const [sizes, setSizes] = useState<Partial<Record<string, number>> | null>(null)
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const [isExporting, setIsExporting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [leftOut, setLeftOut] = useState<LeftOut[] | null>(null)
  /** How many items the last file holds, until the choice of stanzas changes. */
  const [held, setHeld] = useState<number | null>(null)

  const loadSizes = useCallback(async () => {
    try {
      setError(null)
      const response = await countExportSizes()
      setSizes(response.sizes)
      // Every stanza offered that has rows starts ticked.
      setSelected(new Set(offeredStanzas(response.sizes).filter((stanza) => (response.sizes[stanza.type] ?? 0) > 0).map((stanza) => stanza.type)))
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Failed to count export sizes.'))
    }
  }, [translate])

  useEffect(() => {
    void loadSizes()
  }, [loadSizes])

  function toggle(type: string) {
    const next = new Set(selected)
    if (next.has(type)) next.delete(type)
    else next.add(type)
    setSelected(next)
    setHeld(null)
  }

  async function handleDownload() {
    if (selected.size === 0) return
    setIsExporting(true)
    setError(null)
    setLeftOut(null)
    setHeld(null)
    try {
      // In the tab's order, so the request reads the way the list does.
      const asked = EXPORTABLE_STANZAS.map((stanza) => stanza.type).filter((type) => selected.has(type))
      const response = await exportRecipe(asked)
      downloadAsJsonFile(response.recipe, 'siren-export')
      setHeld(itemsInFile(response.recipe, asked))
      setLeftOut(
        EXPORTABLE_STANZAS.flatMap((stanza) => (response.skipped?.[stanza.type] ?? []).map((entry) => ({ ...entry, stanza: stanza.label })))
      )
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Export failed.'))
    } finally {
      setIsExporting(false)
    }
  }

  const totalSelectedItems = Array.from(selected).reduce<number>(
    (sum, type) => sum + (sizes?.[type] ?? 0),
    0
  )
  const leftOutCount = leftOut?.length ?? 0

  /**
   * Before a download, what the ticked stanzas count. After one, what the
   * file holds and how many records the list below says it left out, so
   * the two numbers agree with the file.
   */
  const countLine =
    held === null
      ? translate(`Selected: ${totalSelectedItems.toLocaleString()} item${totalSelectedItems === 1 ? '' : 's'}`)
      : [
          fillCount(translatePlural('The file holds {count} item.', 'The file holds {count} items.', held), held),
          leftOutCount > 0
            ? fillCount(translatePlural('{count} was left out, listed below.', '{count} were left out, listed below.', leftOutCount), leftOutCount)
            : '',
        ]
          .filter(Boolean)
          .join(' ')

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
            {offeredStanzas(sizes).map(({ type, label }) => {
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
                      {translate(label)}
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
          <p className="text-sm text-muted-foreground">{countLine}</p>
          <Button onClick={handleDownload} disabled={isExporting || selected.size === 0}>
            <Download className="mr-2 h-4 w-4" />
            {isExporting ? translate('Generating…') : translate('Download recipe JSON')}
          </Button>
        </div>

        {leftOut && leftOut.length > 0 && (
          <section aria-label={translate('Left out of the file')} className="rounded-md border">
            <div className="border-b bg-muted/50 px-4 py-2 text-sm">
              <span className="font-medium">{translate('Left out of the file')}</span>
            </div>
            <ul className="divide-y text-sm">
              {leftOut.map((entry) => (
                <li key={`${entry.stanza}-${entry.id}`} className="px-4 py-2">
                  <span>
                    {entry.name} ({translate(entry.stanza)})
                  </span>
                  <p className="mt-1 text-xs text-muted-foreground">
                    {translate(SKIP_REASONS[entry.reason] ?? 'It couldn\'t go in this file.')}
                  </p>
                </li>
              ))}
            </ul>
          </section>
        )}
      </CardContent>
    </Card>
  )
}
