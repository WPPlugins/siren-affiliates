import { useEffect, useMemo, useRef, useState, type ComponentType, type ReactNode } from 'react'
import { ApiRequestError } from '@service/api/client'
import {
  RECIPE_ALREADY_APPLIED,
  applyRecipe,
  listRecipeImports,
  previewRecipe,
  type ImportJobSnapshot,
  type PreviewResult,
  type PreviewSectionType,
  type ValidationError,
} from '@service/api/recipes'
import { Link } from '@service/components/Link'
import { Button, Card, CardContent, CardHeader, CardTitle } from '@service/components/ui'
import { usePlatform, type ImportInvitationEditorProps } from '@service/contexts/platform'
import { useImportJobPolling } from '@service/hooks/useImportJobPolling'
import { useTranslation } from '@service/i18n'
import type { FormRequirement } from '@service/utils/form-requirements'
import type { CsvRow } from './csv'
import { MappingStep } from './MappingStep'
import { SKIP, mappingProblems, rememberedMapping, sourceMapping, suggestMapping } from './mapping'
import { allRowProblems, previewCounts } from './preview'
import { PreviewStep } from './PreviewStep'
import { importKeyFor, isFinished } from './results'
import { ResultStep } from './ResultStep'
import { lineOfKey } from './rows'
import type { ColumnMapping, ImportTypeDefinition } from './types'
import { TypeStep } from './TypeStep'
import { UploadStep, type LoadedFile } from './UploadStep'
import { findImportType, suggestImportTypes, type RegisteredImportType } from './importTypes'
import { RecipePanel } from './RecipePanel'

export type ImportStepKey = 'upload' | 'type' | 'map' | 'choose' | 'preview' | 'result'

/** The steps of one import type, after the file and its type are known. */
const STEP_ORDER: ImportStepKey[] = ['map', 'choose', 'preview', 'result']

/**
 * Every screen's title in order, for a host that draws a step bar, such as
 * the recipe import wizard. A file already read skips the upload, and a known
 * type skips its question. A screen's `total` says whether the type asks what
 * every row gets.
 */
export function csvImportStepTitles(
  total: number,
  { asksFile, asksType }: { asksFile: boolean; asksType: boolean },
  translate: (text: string) => string,
): string[] {
  const before = (asksFile ? 1 : 0) + (asksType ? 1 : 0)
  const asksChoices = total - before === STEP_ORDER.length
  return [
    ...(asksFile ? [translate('Upload your list')] : []),
    ...(asksType ? [translate('What’s in this file?')] : []),
    translate('Match your columns'),
    ...(asksChoices ? [translate('Choose what they get')] : []),
    translate('Check your list'),
    translate('Your import'),
  ]
}

/** A button a screen hands to whatever draws it. */
export interface ImportScreenAction {
  label: string
  onClick: () => void | Promise<void>
  disabled?: boolean
  /**
   * What the person must fix on this screen before the action can run, in
   * main's needs shape, such as `{ key: 'row:row-3', message: 'Fix or drop
   * this row', targetId: 'import-error-row-3' }` for each row with an error
   * on "Check your list" (packet B2b). A host that reads it, the recipe
   * import wizard's CsvWizardScreen, keeps the button pressable with
   * `aria-disabled` while it lists anything. Hosts that don't read it keep
   * `disabled`, which still covers every reason.
   */
  needs?: FormRequirement[]
  /** Marks each place `needs` points at, so the screen shows its prompt. The host calls it on a press, before taking the person there. */
  showNeeds?: () => void
}

/** One screen of the import, for the page or the wizard to draw. */
export interface ImportScreen {
  key: ImportStepKey
  title: string
  body: ReactNode
  /** The one way forward. Null when the screen has none, such as while the import runs. */
  primary: ImportScreenAction | null
  /** Back to the screen before. Null on the first screen with nowhere to go, and once the import ran. */
  back: (() => void) | null
  /** Where the screen sits among the screens, counting from one. */
  position: number
  total: number
}

/** What every import screen shares, whichever type the file holds. */
export interface ImportHostProps {
  /** A page of its own, or the onboarding wizard's one-question screens. */
  variant?: 'page' | 'wizard'
  /** Draws each screen. The page draws a card when this is left out. */
  renderScreen?: (screen: ImportScreen) => ReactNode
  /** The email editor. Left out, the platform's is used, and with none the import sends no email. */
  invitationEditor?: ComponentType<ImportInvitationEditorProps> | null
  /** An import that already ran, to open on its result. */
  jobId?: string | null
  /** The import was handed to Siren, with its job. */
  onApplied?: (jobId: string) => void
  /** The import finished. */
  onFinished?: (snapshot: ImportJobSnapshot) => void
  /** The result screen's way forward, such as the wizard's Continue. */
  finish?: ImportScreenAction
  /** The list the page's result links to. */
  listPath?: string
}

/** What one type's steps get from the screen around them. */
export interface ImportStepsProps extends ImportHostProps {
  /** The file, read and parsed. Null only when opening an import that already ran. */
  file: LoadedFile | null
  /** Choices to start from, such as the program the wizard set up. They hold until the merchant changes them. */
  presetChoices?: Record<string, unknown>
  /** Back from the mapping, to the type or the file. */
  onBack: (() => void) | null
  /** How many screens come before these, such as the file and its type. */
  before: number
  /** Starts again with another file, from the page's result. */
  onStartOver?: () => void
}

function previewErrorMessage(err: unknown, fallback: string): string {
  if (err instanceof ApiRequestError && Array.isArray(err.data?.errors)) {
    const errors = err.data.errors as ValidationError[]
    const messages = errors.slice(0, 3).map((each) => each.humanMessage ?? each.message)
    if (messages.length > 0) return messages.join(' ')
  }
  return err instanceof Error && err.message ? err.message : fallback
}

/** A preview's section for one stanza. */
function sectionOf(result: PreviewResult | null, type: PreviewSectionType) {
  return result?.preview.sections.find((section) => section.type === type) ?? null
}

/**
 * Imports records of one kind from any CSV file. The file is read in the
 * browser, its columns matched to the kind's fields, and the rows turned into
 * a recipe that goes through the same preview and apply as every other
 * recipe. The recipe is the one way an import writes, as it is for MCP and
 * Beacon.
 *
 * Up to five screens: the file, its columns, what every row gets (for a kind
 * that asks), a check of every row, and the result. A page draws them as
 * cards, and the onboarding wizard draws them one at a time through
 * `renderScreen`.
 */
/**
 * What the person must fix on "Check your list" before Import runs, in main's
 * needs shape (packet B2b): each row with an error, then the invitation email
 * when this site can't send it. Each points at the place PreviewStep marks.
 */
export function csvPreviewNeeds(problems: Array<[string, unknown]>, emailBlocked: boolean, translate: (text: string) => string): FormRequirement[] {
  return [
    ...problems.map(([key]) => ({ key: `row:${key}`, message: translate('Fix or drop this row'), targetId: `import-error-${key}` })),
    ...(emailBlocked ? [{ key: 'emails', message: translate('Turn off the invitation email'), targetId: 'import-email-summary' }] : []),
  ]
}

export function ImportSteps<Choices, Lookups>({
  definition,
  file,
  variant = 'page',
  renderScreen,
  presetChoices: presetRecord,
  invitationEditor,
  jobId: resumeJobId = null,
  onApplied,
  onFinished,
  onBack,
  before,
  onStartOver,
  finish,
  listPath,
}: ImportStepsProps & { definition: ImportTypeDefinition<Choices, Lookups> }) {
  const presetChoices = presetRecord as Partial<Choices> | undefined
  const { translate, translatePlural } = useTranslation()
  const { planAllows, extensions } = usePlatform()
  const hiddenFields = definition.hiddenFields?.(planAllows) ?? []
  const fields = definition.fields.filter((field) => !hiddenFields.includes(field.id))
  const Editor = definition.emails ? (invitationEditor !== undefined ? invitationEditor : (extensions.collaboratorImportInvitation ?? null)) : null
  const ChoicesStep = definition.ChoicesStep
  const ExistingChoice = definition.ExistingChoice
  const stepOrder = STEP_ORDER.filter((key) => key !== 'choose' || ChoicesStep)

  const [step, setStep] = useState<ImportStepKey>(resumeJobId || !file ? 'result' : 'map')
  const [mapping, setMapping] = useState<ColumnMapping[]>([])
  const [usingRemembered, setUsingRemembered] = useState(false)
  const [remembered, setRemembered] = useState<Record<string, string> | null>(null)
  const [lookups, setLookups] = useState<Lookups>(definition.emptyLookups)
  const [choices, setChoices] = useState<Choices>({ ...definition.defaultChoices, ...presetChoices })
  const touched = useRef(new Set<string>())
  const [edits, setEdits] = useState<Record<number, Record<number, string>>>({})
  const [dropped, setDropped] = useState<number[]>([])
  const [emailsAvailable, setEmailsAvailable] = useState<boolean | null>(null)
  const [preview, setPreview] = useState<{ result: PreviewResult | null; loading: boolean; error: string | null }>({
    result: null,
    loading: false,
    error: null,
  })
  const [applying, setApplying] = useState(false)
  const [applyError, setApplyError] = useState<string | null>(null)
  const [jobId, setJobId] = useState<string | null>(resumeJobId)
  const [alreadyApplied, setAlreadyApplied] = useState(false)
  const [held, setHeld] = useState(false)
  // A press of Import while rows need a fix marks each of them (packet B2b).
  const [needsShown, setNeedsShown] = useState(false)
  const { snapshot, error: pollError } = useImportJobPolling(jobId)

  // The records names in the file resolve against, and the choices pick from.
  const allowed = useRef(planAllows)
  allowed.current = planAllows
  const hiddenKey = hiddenFields.join(',')
  useEffect(() => {
    let live = true
    definition
      .loadLookups(allowed.current)
      .then((loaded) => {
        if (live) setLookups(loaded)
      })
      .catch(() => undefined)
    return () => {
      live = false
    }
  }, [definition, hiddenKey])

  // The mapping the last CSV import used, to start this one from.
  useEffect(() => {
    let live = true
    listRecipeImports(25)
      .then((response) => {
        const csv = [...response.items]
          .filter((item) => item.source?.kind === 'csv' && item.source.mapping && Object.keys(item.source.mapping).length > 0)
          .sort((a, b) => (b.dateCreated ?? '').localeCompare(a.dateCreated ?? ''))[0]
        if (live && csv?.source) setRemembered(csv.source.mapping)
      })
      .catch(() => undefined)
    return () => {
      live = false
    }
  }, [])

  // A preset, such as the wizard's program, can arrive after the screen opens.
  const presetKey = JSON.stringify(presetChoices ?? {})
  useEffect(() => {
    const preset = Object.entries(presetChoices ?? {}).filter(([key]) => !touched.current.has(key))
    if (preset.length > 0) setChoices((current) => ({ ...current, ...Object.fromEntries(preset) }))
    // The key stands for the preset.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [presetKey])

  const withoutHidden = (next: ColumnMapping[]) => next.map((each) => (hiddenFields.includes(each.field) ? { field: SKIP } : each))

  // The mapping starts from the last CSV import's, where it knew these headers, or from guesses.
  const headersKey = file?.csv.headers.join('\u0000') ?? ''
  const mappingTouched = useRef(false)
  useEffect(() => {
    if (!file || mappingTouched.current) return
    const fromLast = rememberedMapping(file.csv.headers, remembered, fields, definition.customFields)
    setMapping(withoutHidden(fromLast ?? suggestMapping(file.csv.headers, fields)))
    setUsingRemembered(fromLast !== null)
    // A mapping that arrives after the merchant changed something stays out of the way.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [headersKey, remembered])

  const rows = useMemo<CsvRow[]>(() => {
    if (!file) return []
    const gone = new Set(dropped)
    return file.csv.rows
      .filter((row) => !gone.has(row.line))
      .map((row) => {
        const fixed = edits[row.line]
        return fixed ? { line: row.line, cells: row.cells.map((value, column) => fixed[column] ?? value) } : row
      })
  }, [file, edits, dropped])
  const rowsByLine = useMemo(() => new Map(rows.map((row) => [row.line, row])), [rows])

  const editorShown = Editor !== null && emailsAvailable !== false
  const sendsEmail = editorShown && Boolean(definition.emails?.sends(choices))

  const built = useMemo(
    () =>
      definition.buildRecipe({
        fileName: file?.name ?? 'file.csv',
        headers: file?.csv.headers ?? [],
        rows,
        mapping,
        choices,
        lookups,
        emailsAllowed: editorShown,
      }),
    [definition, file, rows, mapping, choices, lookups, editorShown]
  )

  // Can this site send the emails? Asked once, with one row, before the merchant chooses.
  const firstKey = built.keys[0]
  useEffect(() => {
    if (step !== 'choose' || Editor === null || !definition.emails || emailsAvailable !== null || !firstKey) return
    let live = true
    previewRecipe(definition.emails.probe(built.recipe, firstKey))
      .then((result) => {
        const invitations = sectionOf(result, definition.type)?.invitations ?? result.preview.invitations ?? result.invitations
        if (live && invitations) setEmailsAvailable(invitations.available)
      })
      .catch(() => undefined)
    return () => {
      live = false
    }
    // Asked once per file, when the choices first show.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [step, Editor, emailsAvailable, firstKey])

  // The preview, again after each change on the check screen.
  const recipeSignature = useMemo(() => (step === 'preview' ? JSON.stringify(built.recipe) : ''), [step, built])
  const request = useRef(0)
  useEffect(() => {
    if (step !== 'preview') return
    const id = ++request.current
    if (built.keys.length === 0) {
      setPreview({ result: null, loading: false, error: null })
      return
    }
    setPreview((current) => ({ ...current, loading: true, error: null }))
    const timer = setTimeout(() => {
      previewRecipe(built.recipe)
        .then((result) => {
          if (id === request.current) setPreview({ result, loading: false, error: null })
        })
        .catch((err) => {
          if (id === request.current) {
            setPreview({ result: null, loading: false, error: previewErrorMessage(err, translate('Siren could not check your file. Try again.')) })
          }
        })
    }, 400)
    return () => clearTimeout(timer)
    // The signature stands for the recipe.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [step, recipeSignature])

  const section = sectionOf(preview.result, definition.type)
  const entries = section?.entries
  const invitations = section?.invitations ?? preview.result?.preview.invitations ?? preview.result?.invitations ?? null
  const counts = preview.result || built.keys.length === 0 ? previewCounts(built, entries) : null
  const problems = useMemo(() => {
    const all = allRowProblems(built, entries, mapping, definition.columnForField)
    return Object.entries(all).sort(([a], [b]) => (lineOfKey(a) ?? 0) - (lineOfKey(b) ?? 0))
  }, [built, entries, mapping, definition])
  const notices = useMemo(
    () =>
      built.keys
        .map((key) => [key, entries?.[key]?.notices ?? []] as [string, Array<{ field: string; message: string }>])
        .filter(([, list]) => list.length > 0),
    [built, entries]
  )

  const finished = isFinished(snapshot)
  const reported = useRef(false)
  useEffect(() => {
    if (finished && snapshot && !reported.current) {
      reported.current = true
      onFinished?.(snapshot)
    }
    // Reports once, when the import finishes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [finished])

  const changeChoices = (patch: Partial<Choices>) => {
    for (const key of Object.keys(patch)) touched.current.add(key)
    setChoices((current) => ({ ...current, ...patch }))
  }

  const edit = (line: number, column: number, value: string) =>
    setEdits((current) => ({ ...current, [line]: { ...(current[line] ?? {}), [column]: value } }))
  const drop = (line: number) => setDropped((current) => (current.includes(line) ? current : [...current, line]))
  const dropAll = () => {
    const lines = problems.map(([key]) => lineOfKey(key)).filter((line): line is number => line !== null)
    setDropped((current) => [...new Set([...current, ...lines])])
  }

  const apply = async () => {
    if (!file) return
    setApplying(true)
    setApplyError(null)
    try {
      const importKey = await importKeyFor(file.text, mapping, choices, { edits, dropped })
      const source = { kind: 'csv' as const, fileName: file.name, mapping: sourceMapping(file.csv.headers, mapping) }
      const started = await applyRecipe(built.recipe, { importKey, source })
      setHeld(Boolean(sendsEmail && invitations?.held))
      setJobId(started.jobId)
      setStep('result')
      onApplied?.(started.jobId)
    } catch (err) {
      const earlier = err instanceof ApiRequestError && err.code === RECIPE_ALREADY_APPLIED ? err.data?.jobId : null
      if (typeof earlier === 'string' && earlier !== '') {
        setAlreadyApplied(true)
        setJobId(earlier)
        setStep('result')
        onApplied?.(earlier)
      } else {
        setApplyError(err instanceof Error && err.message ? err.message : translate('The import could not start. Try again.'))
      }
    } finally {
      setApplying(false)
    }
  }

  const headers = file?.csv.headers ?? []
  const problemsInMapping = file ? [...mappingProblems(headers, mapping, fields), ...(definition.mappingProblems?.(headers, mapping) ?? [])] : []
  const importCount = counts ? (definition.importCount?.(counts, choices) ?? counts.added + counts.existing) : 0
  const emailBlocked = sendsEmail && invitations !== null && !invitations.available
  const previewNeeds = csvPreviewNeeds(problems, emailBlocked, translate)
  const fileName = file?.name ?? snapshot?.source?.fileName ?? `${definition.nouns.many}.csv`
  const goTo = (key: ImportStepKey) => () => setStep(key)
  const after = (key: ImportStepKey) => stepOrder[stepOrder.indexOf(key) + 1]
  const previous = (key: ImportStepKey) => stepOrder[stepOrder.indexOf(key) - 1]

  const screens: Record<Exclude<ImportStepKey, 'upload' | 'type'>, Omit<ImportScreen, 'position' | 'total'>> = {
    map: {
      key: 'map',
      title: translate('Match your columns'),
      body: (
        <MappingStep
          headers={headers}
          rows={file?.csv.rows ?? []}
          mapping={mapping}
          onChange={(next) => {
            mappingTouched.current = true
            setMapping(next)
          }}
          fields={fields}
          customFields={definition.customFields}
          remembered={usingRemembered}
          onUseSuggestions={() => {
            mappingTouched.current = true
            setMapping(withoutHidden(suggestMapping(headers, fields)))
            setUsingRemembered(false)
          }}
          problems={problemsInMapping}
          note={definition.mappingNote?.(headers) ?? null}
        />
      ),
      primary: { label: translate('Continue'), onClick: goTo(after('map')), disabled: problemsInMapping.length > 0 },
      back: onBack,
    },
    choose: {
      key: 'choose',
      title: translate('Choose what they get'),
      body: ChoicesStep ? (
        <ChoicesStep
          lookups={lookups}
          planAllows={planAllows}
          choices={choices}
          onChange={changeChoices}
          editor={editorShown ? Editor : null}
          compact={variant === 'wizard'}
        />
      ) : null,
      primary: { label: translate('Continue'), onClick: goTo('preview') },
      back: goTo('map'),
    },
    preview: {
      key: 'preview',
      title: translate('Check your list'),
      body: (
        <>
          <PreviewStep
            headers={headers}
            rows={rowsByLine}
            counts={counts}
            problems={problems}
            notices={notices}
            loading={preview.loading}
            error={preview.error}
            nouns={definition.nouns}
            countLabels={definition.countLabels}
            existingChoice={ExistingChoice ? <ExistingChoice choices={choices} onChange={changeChoices} /> : undefined}
            invitations={invitations}
            sendsEmail={sendsEmail}
            labelColumn={definition.columnForField(definition.labelField, mapping)}
            onEdit={edit}
            onDrop={drop}
            onDropAll={dropAll}
            marked={needsShown}
          />
          {built.keys.length > 0 && <RecipePanel recipe={built.recipe} fileName={fileName} />}
          {applyError && (
            <p role="alert" className="mt-4 text-sm text-destructive">
              {applyError}
            </p>
          )}
        </>
      ),
      primary: {
        label: applying
          ? translate('Importing...')
          : importCount === 0
            ? translate('Nothing to import')
            : translatePlural('Import {n} {one}', 'Import {n} {many}', importCount)
                .replace('{n}', importCount.toLocaleString())
                .replace('{one}', definition.nouns.one)
                .replace('{many}', definition.nouns.many),
        onClick: apply,
        disabled: applying || preview.loading || preview.error !== null || problems.length > 0 || importCount === 0 || emailBlocked,
        needs: previewNeeds,
        showNeeds: () => setNeedsShown(true),
      },
      back: goTo(previous('preview')),
    },
    result: {
      key: 'result',
      title: !finished ? translate('Importing your list') : snapshot?.status === 'failed' ? translate('The import stopped') : translate('Your import is done'),
      body: (
        <div className="space-y-6">
          <ResultStep snapshot={snapshot} error={pollError} held={held} alreadyApplied={alreadyApplied} fileName={fileName} definition={definition} />
          {variant === 'page' && finished && (
            <div className="flex flex-wrap gap-2">
              {(listPath ?? definition.listPath) && (
                <Button asChild>
                  <Link to={listPath ?? definition.listPath ?? '/'}>{translate('View {records}').replace('{records}', definition.nouns.many)}</Link>
                </Button>
              )}
              {onStartOver && (
                <Button variant="outline" onClick={onStartOver}>
                  {translate('Import another file')}
                </Button>
              )}
            </div>
          )}
        </div>
      ),
      primary: finished && finish ? finish : null,
      back: null,
    },
  }

  const shown = step === 'upload' || step === 'type' ? 'map' : step
  const screen: ImportScreen = { ...screens[shown], position: before + stepOrder.indexOf(shown) + 1, total: before + stepOrder.length }

  return <>{renderScreen ? renderScreen(screen) : <PageScreen screen={screen} />}</>
}

export interface CsvImportProps extends ImportHostProps {
  /**
   * The kind of record the file holds, such as `collaborators`, when the
   * screen already knows it. Left out, the merchant says which after the
   * file, with Siren's guess from its headers picked.
   */
  type?: string
  /** A file already read, such as one dropped on the Import screen. The flow starts after it. */
  initialFile?: LoadedFile
  /** Choices to start from, such as the program the wizard set up. */
  presetChoices?: Record<string, unknown>
  /** Back from the first screen. */
  onExit?: () => void
}

/**
 * The one CSV import. Every screen that imports a CSV uses it, with the same
 * steps: the file, what it holds, its columns, what every row gets, a check
 * of every row with the recipe it makes, and the result. A screen that knows
 * the type passes it and skips the question. Only the chrome differs, through
 * `renderScreen`, such as the wizard's full screen and footer.
 *
 * The file becomes a recipe, which goes through the same preview and apply
 * as every other recipe. That recipe is the one way an import writes, as it
 * is for MCP and Beacon.
 */
export function CsvImport({ type: knownType, initialFile, presetChoices, onExit, ...host }: CsvImportProps) {
  const { translate } = useTranslation()
  const known = knownType ? findImportType(knownType) : null
  const [file, setFile] = useState<LoadedFile | null>(initialFile ?? null)
  const [chosen, setChosen] = useState<RegisteredImportType | null>(
    () => known ?? (initialFile ? (suggestImportTypes(initialFile.csv.headers)[0]?.type ?? null) : null)
  )
  const [stage, setStage] = useState<'upload' | 'type' | 'steps'>(
    host.jobId && known ? 'steps' : initialFile ? (known ? 'steps' : 'type') : 'upload'
  )
  // A new file starts its steps afresh.
  const [loads, setLoads] = useState(0)
  const asksType = known === null
  const before = (initialFile ? 0 : 1) + (asksType ? 1 : 0)
  const suggestions = useMemo(() => (file ? suggestImportTypes(file.csv.headers) : []), [file])

  const loadFile = (loaded: LoadedFile) => {
    setFile(loaded)
    setLoads((count) => count + 1)
    if (asksType) {
      setChosen(suggestImportTypes(loaded.csv.headers)[0]?.type ?? null)
      setStage('type')
    } else {
      setStage('steps')
    }
  }

  const backFromSteps = asksType ? () => setStage('type') : initialFile ? (onExit ?? null) : () => setStage('upload')
  const backFromType = initialFile ? (onExit ?? null) : () => setStage('upload')
  const startOver = () => {
    setFile(null)
    if (asksType) setChosen(null)
    setStage(initialFile ? 'type' : 'upload')
    if (initialFile) onExit?.()
  }
  const draw = (screen: ImportScreen) => (host.renderScreen ? host.renderScreen(screen) : <PageScreen screen={screen} />)

  if (stage === 'steps' && chosen) {
    const Steps = chosen.Steps
    return (
      <Steps
        key={`${chosen.type}-${loads}`}
        {...host}
        file={file}
        presetChoices={presetChoices}
        onBack={backFromSteps}
        before={before}
        onStartOver={startOver}
      />
    )
  }

  if (stage === 'type' && file) {
    return draw({
      key: 'type',
      title: translate('What’s in this file?'),
      body: <TypeStep suggestions={suggestions} chosen={chosen?.type ?? null} onChoose={(type) => setChosen(findImportType(type))} />,
      primary: { label: translate('Continue'), onClick: () => setStage('steps'), disabled: chosen === null },
      back: backFromType,
      position: before,
      total: before + (chosen?.screens ?? 4),
    })
  }

  return draw({
    key: 'upload',
    title: translate('Upload your list'),
    body: <UploadStep file={file} onLoaded={loadFile} />,
    primary: { label: translate('Continue'), onClick: () => setStage(asksType ? 'type' : 'steps'), disabled: !file },
    back: onExit ?? null,
    position: 1,
    total: before + (chosen?.screens ?? 4),
  })
}

/** A screen on the page: a card with Back and the way forward under it. */
function PageScreen({ screen }: { screen: ImportScreen }) {
  const { translate } = useTranslation()
  return (
    <div className="space-y-3" data-testid={`import-screen-${screen.key}`}>
      <p className="text-sm text-muted-foreground">
        {translate('Step {n} of {total}').replace('{n}', String(screen.position)).replace('{total}', String(screen.total))}
      </p>
      <Card>
        <CardHeader>
          <CardTitle>{screen.title}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-6">
          {screen.body}
          {(screen.back || screen.primary) && (
            <div className="flex flex-wrap gap-2 border-t pt-4">
              {screen.primary && (
                <Button onClick={() => void screen.primary?.onClick()} disabled={screen.primary.disabled}>
                  {screen.primary.label}
                </Button>
              )}
              {screen.back && (
                <Button variant="outline" onClick={screen.back}>
                  {translate('Back')}
                </Button>
              )}
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  )
}
