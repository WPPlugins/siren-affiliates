import { useEffect, useId, useRef, useState, type ReactNode } from 'react'
import { flushSync } from 'react-dom'
import { ExternalLink } from 'lucide-react'
import type { ProgramStatus } from '@core/types/program'
import type { RecipeVariablePreview } from '@service/api/recipes'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import type { ColumnDef } from '@service/components/data-table'
import { EditorSectionCard } from '@service/components/editor/EditorSectionCard'
import { cardPrompt } from '@service/components/editor/stepsNeedingAnswer'
import { Button } from '@service/components/ui'
import { fill, useTranslation } from '@service/i18n'
import { ProgramStatusBadge } from '@service/screens/programs/ProgramStatusBadge'
import type { FormRequirement } from '@service/utils/form-requirements'
import { Link } from '@service/components/Link'
import { useRecipeVariableRecords, type RecipeVariableRecord } from './useRecipeVariableRecords'

export interface RecipeVariablesStepProps {
  /** The recipe's variables, as the preview lists them. */
  variables: RecipeVariablePreview[]
  /** The answers so far, each identifier to a record id. */
  answers: Record<string, number>
  /** The chosen records' names, by identifier, as the store keeps them. */
  answerNames: Record<string, string>
  /** The chosen programs' statuses, by identifier, as the store keeps them. */
  answerStatuses?: Record<string, string>
  /**
   * What is still missing, after a press of Continue or "Import recipe", as
   * `importRequirements` lists it. Empty before the first press, so no card
   * is highlighted on arrival.
   */
  missing: FormRequirement[]
  /** The server's refusals by identifier, from `errorsByVariable`. */
  errors: Record<string, string>
  /** Called with the chosen record's id, name and, for a program, status. */
  onAnswer: (key: string, recordId: number, name: string, status?: string) => void
  /** Called once a card knows whether its type has any records at all, so the wizard can ask to create one first. */
  onEmptyChange?: (type: string, empty: boolean) => void
}

/**
 * The records step. The wizard's step heading names it, such as "Choose
 * your program", so the step adds no heading of its own.
 *
 * One EditorSectionCard, variant `step`, per variable: `id` is
 * `variable-<identifier>`, so the card renders as `sec-variable-<identifier>`,
 * its title is the variable's `name`, and its `needs` prop is
 * `cardPrompt(missing, 'variable-<identifier>')`, which turns the card amber
 * with its prompt once a press found it unanswered. Inside, in one column:
 *
 * - The variable's `help`, when it has one.
 * - The state line, in an `aria-live="polite"` region:
 *   - nothing chosen: "No program chosen yet." (muted), hidden while the
 *     amber prompt says the same,
 *   - chosen: the record's name at body size with its status badge, and for
 *     an inactive or draft program one muted line on when the bonus counts
 *     its sales,
 *   - refused: the server's message in the amber prompt's color, as a
 *     `role="alert"` paragraph the button names with `aria-describedby`,
 *   - no records of the type at all: "You have no programs yet. Create one
 *     in a new tab, then come back here to choose it." and an outline
 *     button "Create a program" that opens /programs/new in a new tab
 *     (/program-groups/new for a group). The hook refetches when the window
 *     regains focus, and the card turns to "No program chosen yet." with no
 *     reload.
 * - "Also chosen for …" when another variable of the same type holds the
 *   same record. Two variables may name one record.
 * - The button: "Choose a program", "Change program" once chosen, or
 *   "Choose another program" after a refusal ("program group" forms to
 *   match), full width on a phone. Its accessible name adds the variable,
 *   "Change program for Dealer program".
 *
 * The button opens BulkPickerModal with `selection` 'one', titled "Choose a
 * program for Dealer program", the variable's `help` as its description,
 * search labelled "Search programs", columns name and status, ten rows a
 * page sorted by name, `initialSelectedIds` and `currentLabel` holding the
 * current answer. Its add button reads "Use this program". Adding calls
 * `onAnswer`, and focus returns to the card's button, now "Change program".
 * Records come from {@link useRecipeVariableRecords}.
 *
 * A variable of a type this site can't provide, which only the mock server
 * or an older server lets through to here, shows "This recipe needs a kind of
 * record this site can't provide. Import a different recipe." in place of the
 * button.
 */
export function RecipeVariablesStep({ variables, answers, answerNames, answerStatuses = {}, missing, errors, onAnswer, onEmptyChange }: RecipeVariablesStepProps): ReactNode {
  return (
    <div className="space-y-3">
      {variables.map((variable) => (
        <RecipeVariableCard
          key={variable.key}
          variable={variable}
          answer={answers[variable.key]}
          answerName={answerNames[variable.key]}
          answerStatus={answerStatuses[variable.key]}
          alsoChosenFor={variables.filter((other) => other.key !== variable.key && other.type === variable.type && isAnswered(answers[other.key]) && answers[other.key] === answers[variable.key])}
          needs={cardPrompt(missing, variableCardId(variable.key))}
          error={errors[variable.key]}
          onAnswer={onAnswer}
          onEmptyChange={onEmptyChange}
        />
      ))}
    </div>
  )
}

/** The id EditorSectionCard takes for a variable's card. It renders as `sec-variable-<key>`. */
const variableCardId = (key: string) => `variable-${key}`

const isAnswered = (answer: number | undefined): answer is number => typeof answer === 'number' && Number.isInteger(answer) && answer > 0

/** The words a card and its picker use for one type. */
interface TypeWords {
  choose: string
  change: string
  chooseAnother: string
  pickerTitle: string
  search: string
  noMatch: string
  use: string
  nothingChosen: string
  none: string
  create: string
  createPath: string
}

function typeWords(type: string, name: string, translate: (text: string) => string): TypeWords | null {
  if (type === 'program') {
    return {
      choose: translate('Choose a program'),
      change: translate('Change program'),
      chooseAnother: translate('Choose another program'),
      pickerTitle: fill(translate('Choose a program for {name}'), { name }),
      search: translate('Search programs'),
      noMatch: translate('No programs match that search.'),
      use: translate('Use this program'),
      nothingChosen: translate('No program chosen yet.'),
      none: translate('You have no programs yet. Create one in a new tab, then come back here to choose it.'),
      create: translate('Create a program'),
      createPath: '/programs/new',
    }
  }
  // The flag is read here, not through providesRecordType, so the free plugin's build drops the program group route.
  if (type === 'programGroup' && import.meta.env.FEATURE_PROGRAM_GROUPS) {
    return {
      choose: translate('Choose a program group'),
      change: translate('Change program group'),
      chooseAnother: translate('Choose another program group'),
      pickerTitle: fill(translate('Choose a program group for {name}'), { name }),
      search: translate('Search program groups'),
      noMatch: translate('No program groups match that search.'),
      use: translate('Use this program group'),
      nothingChosen: translate('No program group chosen yet.'),
      none: translate('You have no program groups yet. Create one in a new tab, then come back here to choose it.'),
      create: translate('Create a program group'),
      createPath: '/program-groups/new',
    }
  }
  return null
}

/** The muted line under a chosen program that won't earn yet, or null. */
export function programStatusNote(status: string | undefined, translate: (text: string) => string): string | null {
  if (status === 'inactive') return translate('This program is inactive. The bonus counts its sales once the program runs again.')
  if (status === 'draft') return translate('This program is a draft. The bonus counts its sales once the program goes live.')
  return null
}

interface RecipeVariableCardProps {
  variable: RecipeVariablePreview
  answer: number | undefined
  answerName: string | undefined
  answerStatus: string | undefined
  /** The other variables of the same type that hold the same record. */
  alsoChosenFor: RecipeVariablePreview[]
  needs: string | undefined
  error: string | undefined
  onAnswer: (key: string, recordId: number, name: string, status?: string) => void
  onEmptyChange?: (type: string, empty: boolean) => void
}

function RecipeVariableCard({ variable, answer, answerName, answerStatus, alsoChosenFor, needs, error, onAnswer, onEmptyChange }: RecipeVariableCardProps): ReactNode {
  const { translate } = useTranslation()
  const words = typeWords(variable.type, variable.name, translate)
  const records = useRecipeVariableRecords(variable.type)
  const [picking, setPicking] = useState(false)
  const buttonRef = useRef<HTMLButtonElement>(null)
  const errorId = useId()
  const answered = isAnswered(answer)
  const chosenName = answered ? (answerName || records.nameFor(answer)) : undefined
  const chosenStatus = answered && variable.type === 'program' ? (answerStatus ?? records.statusFor(answer)) : undefined
  const statusNote = programStatusNote(chosenStatus, translate)
  const noRecords = !answered && records.emptyTotal === 0
  // An unanswered card offers its picker once the first page says records
  // exist, or once that page failed, so it never flashes a button that the
  // empty state then replaces.
  const showPickerButton = answered || (records.emptyTotal !== null ? records.emptyTotal > 0 : !records.isLoading)

  const onEmptyChangeRef = useRef(onEmptyChange)
  onEmptyChangeRef.current = onEmptyChange
  const knownType = words !== null
  useEffect(() => {
    if (knownType && records.emptyTotal !== null) onEmptyChangeRef.current?.(variable.type, records.emptyTotal === 0)
  }, [knownType, variable.type, records.emptyTotal])

  const openPicker = () => {
    records.request({ search: '', page: 1, perPage: records.perPage })
    setPicking(true)
  }

  const columns: ColumnDef<RecipeVariableRecord>[] = [
    { id: 'name', header: translate('Name'), cell: (record) => record.name },
    ...(variable.type === 'program'
      ? [{ id: 'status', header: translate('Status'), cell: (record: RecipeVariableRecord) => (record.status ? <ProgramStatusBadge status={record.status as ProgramStatus} /> : null) }]
      : []),
  ]

  const action = words ? (error ? words.chooseAnother : answered ? words.change : words.choose) : ''

  return (
    <EditorSectionCard
      id={variableCardId(variable.key)}
      title={variable.name}
      summary=""
      open
      onOpenChange={() => {}}
      variant="step"
      needs={needs}
    >
      <div className="flex flex-col items-start gap-3">
        <div className="w-full min-w-0 space-y-1 text-sm">
          {variable.help ? <p className="text-muted-foreground">{variable.help}</p> : null}
          {words ? (
            <div aria-live="polite" className="space-y-1">
              {error ? (
                // One problem in one color: the amber prompt's own, which reads at 6.84:1 on the amber card.
                <p id={errorId} role="alert" className="font-medium text-amber-800 dark:text-amber-300">
                  {error}
                </p>
              ) : chosenName ? (
                <>
                  <p className="flex flex-wrap items-center gap-2 break-words text-base font-medium">
                    {chosenName}
                    {chosenStatus ? <ProgramStatusBadge status={chosenStatus as ProgramStatus} /> : null}
                  </p>
                  {statusNote ? <p className="text-muted-foreground">{statusNote}</p> : null}
                </>
              ) : noRecords ? (
                <p>{words.none}</p>
              ) : !answered && !needs ? (
                <p className="text-muted-foreground">{words.nothingChosen}</p>
              ) : null}
            </div>
          ) : null}
          {alsoChosenFor.map((other) => (
            <p key={other.key} className="text-xs text-muted-foreground">
              {fill(translate('Also chosen for "{name}".'), { name: other.name })}
            </p>
          ))}
          {!words ? (
            <p>{translate("This recipe needs a kind of record this site can't provide. Import a different recipe.")}</p>
          ) : null}
        </div>
        {words && noRecords ? (
          <Button asChild variant="outline" className="w-full sm:w-auto">
            {/* The shared Link opens the admin page that routes the editor, on WordPress. */}
            <Link to={words.createPath} target="_blank" rel="noreferrer">
              {words.create}
              <ExternalLink aria-hidden="true" className="size-3.5" />
              <span className="sr-only">{translate('(opens in a new tab)')}</span>
            </Link>
          </Button>
        ) : null}
        {words && showPickerButton ? (
          <Button
            ref={buttonRef}
            type="button"
            variant="outline"
            className="w-full sm:w-auto"
            aria-label={fill(translate('{action} for {name}'), { action, name: variable.name })}
            aria-describedby={error ? errorId : undefined}
            onClick={openPicker}
          >
            {action}
          </Button>
        ) : null}
      </div>
      {words ? (
        <BulkPickerModal<RecipeVariableRecord>
          open={picking}
          onOpenChange={setPicking}
          title={words.pickerTitle}
          description={variable.help ?? undefined}
          items={records.items}
          isLoading={records.isLoading}
          total={records.total}
          page={records.page}
          perPage={records.perPage}
          totalPages={records.totalPages}
          onParamsChange={records.request}
          columns={columns}
          selection="one"
          initialSelectedIds={answered ? [answer] : undefined}
          currentLabel={answered ? chosenName : undefined}
          searchLabel={words.search}
          emptyMessage={words.noMatch}
          addButtonLabel={words.use}
          onAdd={(ids) => {
            const id = ids[0]
            if (id === undefined) return
            const picked = records.items.find((record) => record.id === id)
            const name = picked?.name ?? (id === answer ? chosenName : undefined) ?? records.nameFor(id) ?? String(id)
            onAnswer(variable.key, id, name, picked?.status ?? records.statusFor(id))
            // Close now, so the dialog lets go of focus, and put focus on the
            // card's button, which the answer renames "Change program".
            flushSync(() => setPicking(false))
            buttonRef.current?.focus()
          }}
        />
      ) : null}
    </EditorSectionCard>
  )
}
