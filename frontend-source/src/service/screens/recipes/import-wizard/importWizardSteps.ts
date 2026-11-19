import type { EditorStep } from '@service/components/editor/EditorStepBar'
import type { EditorTranslation } from '@service/components/editor/types'
import type { PreviewResult, RecipeData, RecipeVariablePreview, ValidationError } from '@service/api/recipes'
import type { FormRequirement } from '@service/utils/form-requirements'

/**
 * The recipe import wizard's step keys, in the order they can appear. The
 * wizard opens once the preview is back, so the upload is not a step: the
 * Import screen's upload view stays the way in.
 *
 * - customize: "Customize the recipe", the catalog's customizable fields (Group B, B1).
 * - addons: "Choose add-ons", the catalog's add-ons (Group B, B1).
 * - records: "Choose your program", one card per recipe variable. The
 *   label names the kinds the recipe asks for, see {@link recipeImportSteps}.
 * - review: "Review and import", what the recipe adds and the "Import recipe" button.
 *
 * Progress is not a step. Importing opens the import's detail screen, which
 * polls the job, as it does today. The collaborator CSV import keeps its own
 * steps and is drawn in the wizard's chrome by Group B's adapter (B2a).
 */
export type RecipeImportStepKey = 'customize' | 'addons' | 'records' | 'review'

/** One step of the recipe import wizard. */
export interface RecipeImportStep extends EditorStep {
  key: RecipeImportStepKey
  /** The step bar's name and the step heading, an action such as "Choose your program". */
  label: string
  /** The question the step answers, such as "Which of your programs does this recipe use?". The wizard doesn't draw it, since the step heading says it. */
  title: string
  /** The noun Review lists it under, such as "Programs". */
  shortLabel: string
}

/** What decides which steps the wizard shows. */
export interface RecipeImportWizardInput {
  recipe: RecipeData | null
  preview: PreviewResult['preview'] | null
  /** How many customizable fields the catalog entry offers. Zero outside the catalog (Group B). */
  customizableFieldCount: number
  /** How many add-ons the catalog entry offers. Zero outside the catalog (Group B). */
  addonCount: number
}

/**
 * The wizard's steps for this import, in order. A step with nothing to ask
 * is left out, so a recipe without variables has Review alone. Review is
 * always last. Every string goes through `translate` whole.
 *
 * The records step names what the recipe asks for, by count and kind:
 *
 * | Variables | label | title | shortLabel |
 * |---|---|---|---|
 * | one program | Choose your program | Which of your programs does this recipe use? | Programs |
 * | two or more programs | Choose your programs | Which of your programs does this recipe use? | Programs |
 * | one program group | Choose your program group | Which of your program groups does this recipe use? | Program groups |
 * | two or more program groups | Choose your program groups | Which of your program groups does this recipe use? | Program groups |
 * | both kinds | Choose your programs and groups | Which of your programs and groups does this recipe use? | Programs and groups |
 *
 * A type the site can't provide counts as neither, and the step keeps the
 * program wording.
 *
 * A catalog entry with customizable fields adds "Customize the recipe", and
 * one with add-ons adds "Choose add-ons", both before the records step
 * (packet B1). Outside the catalog both counts are zero.
 */
export function recipeImportSteps(input: RecipeImportWizardInput, i18n: EditorTranslation): RecipeImportStep[] {
  const { translate } = i18n
  const variables = input.preview?.variables ?? []
  const steps: RecipeImportStep[] = []

  if (input.customizableFieldCount > 0) {
    steps.push({ key: 'customize', label: translate('Customize the recipe'), title: translate('Customize the recipe'), shortLabel: translate('Customize') })
  }

  if (input.addonCount > 0) {
    steps.push({ key: 'addons', label: translate('Choose add-ons'), title: translate('Choose add-ons'), shortLabel: translate('Add-ons') })
  }

  if (variables.length > 0) {
    steps.push({ key: 'records', ...recordsStepNames(variables, i18n) })
  }

  steps.push({
    key: 'review',
    label: translate('Review and import'),
    title: translate('Review and import'),
    shortLabel: translate('Review'),
  })

  return steps
}

/** The records step's names, by the kinds of record its variables ask for. */
function recordsStepNames(
  variables: RecipeVariablePreview[],
  { translate }: EditorTranslation,
): Pick<RecipeImportStep, 'label' | 'title' | 'shortLabel'> {
  const programs = variables.filter((variable) => variable.type === 'program').length
  const groups = variables.filter((variable) => variable.type === 'programGroup').length
  const asksPrograms = programs > 0
  const asksGroups = groups > 0

  if (asksPrograms && asksGroups) {
    return {
      label: translate('Choose your programs and groups'),
      title: translate('Which of your programs and groups does this recipe use?'),
      shortLabel: translate('Programs and groups'),
    }
  }

  if (asksGroups) {
    return {
      label: groups === 1 ? translate('Choose your program group') : translate('Choose your program groups'),
      title: translate('Which of your program groups does this recipe use?'),
      shortLabel: translate('Program groups'),
    }
  }

  return {
    label: programs > 1 ? translate('Choose your programs') : translate('Choose your program'),
    title: translate('Which of your programs does this recipe use?'),
    shortLabel: translate('Programs'),
  }
}

/** True when `answer` names a record: a whole number of 1 or more. */
function isAnswer(answer: number | undefined): boolean {
  return typeof answer === 'number' && Number.isInteger(answer) && answer > 0
}

/**
 * The variables still without an answer, in the preview's order. An answer
 * of zero or a negative number counts as none.
 */
export function unansweredVariables(
  variables: RecipeVariablePreview[],
  answers: Record<string, number>,
): RecipeVariablePreview[] {
  return variables.filter((variable) => !isAnswer(answers[variable.key]))
}

/**
 * What the import still needs, one requirement per unanswered variable, in
 * the preview's order, in the shape main's needs pattern reads
 * (`useStepsNeedingAnswer`, `cardPrompt`):
 *
 * `{ key: 'variable:<id>', message: 'Choose a program', targetId: 'sec-variable-<id>' }`
 *
 * The message is "Choose a program" or "Choose a program group" by type,
 * or "Create a program first" ("Create a program group first") when the
 * site has none of that type, listed in `emptyTypes`. A variable of a type
 * the site can't provide gets "Import a different recipe", since no answer
 * can fix it. No requirement carries `step`, so each card wears its own
 * prompt.
 */
/**
 * The name a recipe key in a program limit reads as: the chosen record's
 * name, the variable's name before one is chosen, or the name of a program
 * the recipe makes. An empty string is a key that names a record whose name
 * isn't known yet. Null is a key that names nothing, which the import leaves
 * out of the limit.
 */
export type RecipeKeyName = (kind: 'programs' | 'programGroups', key: string) => string | null

/**
 * Whether this site can provide a record for a variable of `type`: a
 * program everywhere, and a program group where the plan ships program
 * groups. The free plugin's server refuses a program group variable, and
 * its build carries no program group screens, so there the type reads as
 * one this site can't provide.
 */
export function providesRecordType(type: string): boolean {
  return type === 'program' || (type === 'programGroup' && Boolean(import.meta.env.FEATURE_PROGRAM_GROUPS))
}

export function importRequirements(
  variables: RecipeVariablePreview[],
  answers: Record<string, number>,
  { translate }: EditorTranslation,
  emptyTypes: string[] = [],
): FormRequirement[] {
  return unansweredVariables(variables, answers).map((variable) => {
    const empty = emptyTypes.includes(variable.type)
    return {
      key: `variable:${variable.key}`,
      message: variable.type === 'program'
        ? empty ? translate('Create a program first') : translate('Choose a program')
        : providesRecordType(variable.type)
          ? empty ? translate('Create a program group first') : translate('Choose a program group')
          : translate('Import a different recipe'),
      targetId: variableCardTargetId(variable.key),
    }
  })
}

/**
 * The footer sentence for each records requirement, by its key, naming the
 * card: "Choose a program for Dealer program.", "Choose another program for
 * Dealer program." for a refused answer (`refused`), "Create a program for
 * Dealer program first." when the site has none (`emptyTypes`), and the
 * program group forms. A type the site can't provide reads "Import a
 * different recipe.".
 */
export function recordNeedSentences(
  variables: RecipeVariablePreview[],
  { refused, emptyTypes }: { refused: string[]; emptyTypes: string[] },
  { translate }: EditorTranslation,
): Record<string, string> {
  return Object.fromEntries(
    variables.map((variable) => {
      const known = providesRecordType(variable.type)
      const group = known && variable.type === 'programGroup'
      const sentence = !known
        ? translate('Import a different recipe.')
        : refused.includes(variable.key)
          ? group ? translate('Choose another program group for {name}.') : translate('Choose another program for {name}.')
          : emptyTypes.includes(variable.type)
            ? group ? translate('Create a program group for {name} first.') : translate('Create a program for {name} first.')
            : group ? translate('Choose a program group for {name}.') : translate('Choose a program for {name}.')
      return [`variable:${variable.key}`, sentence.replace('{name}', variable.name)]
    }),
  )
}

/**
 * The wizard footer's live message once a press found something missing. It
 * names the thing and never counts steps: one requirement reads its sentence
 * from `sentences` by key, or its own message with a period. Two or more
 * typed values read "Fix each highlighted value.", and any other two or more
 * read "Make a choice on each highlighted card.". Nothing missing reads ''.
 */
export function importNeedsMessage(
  requirements: FormRequirement[],
  sentences: Record<string, string>,
  { translate }: EditorTranslation,
): string {
  if (requirements.length === 0) return ''
  if (requirements.length > 1) {
    return requirements.every((requirement) => requirement.key.startsWith('field:'))
      ? translate('Fix each highlighted value.')
      : translate('Make a choice on each highlighted card.')
  }
  const [only] = requirements
  return sentences[only.key] ?? `${only.message}.`
}

/**
 * The id the records card for `key` renders with. EditorSectionCard prefixes
 * its `id` with `sec-`, so the card's `id` is `variable-<key>`.
 */
export function variableCardTargetId(key: string): string {
  return `sec-variable-${key}`
}

/**
 * Whether the step bar marks `key` done: records once every variable has an
 * answer, customize and addons once visited (Group B). Review is never done.
 */
export function importStepDone(
  key: RecipeImportStepKey,
  variables: RecipeVariablePreview[],
  answers: Record<string, number>,
): boolean {
  if (key === 'records') {
    return unansweredVariables(variables, answers).length === 0
  }

  return false
}

/**
 * The step a refused import returns to, the mirror of programWizard.ts's
 * `stepForMissing`: `records` when any error's path starts with
 * `variableAnswers.`, otherwise null, and the screen shows the refusal as it
 * does today.
 */
export function stepForErrors(errors: ValidationError[]): RecipeImportStepKey | null {
  return errors.some((error) => variableOfPath(error.path) !== null) ? 'records' : null
}

const ANSWER_PATH_PREFIX = 'variableAnswers.'

/** The variable an error path sits on, such as `dealer_program` for `variableAnswers.dealer_program`, or null. */
function variableOfPath(path: string): string | null {
  if (!path.startsWith(ANSWER_PATH_PREFIX)) {
    return null
  }
  const key = path.slice(ANSWER_PATH_PREFIX.length)

  return key === '' ? null : key
}

/**
 * Each refusal's `humanMessage` by the variable it sits on, read from paths
 * `variableAnswers.<id>`. Other errors are left out. An error without a
 * `humanMessage` uses its `message`.
 */
export function errorsByVariable(errors: ValidationError[]): Record<string, string> {
  const messages: Record<string, string> = {}
  for (const error of errors) {
    const key = variableOfPath(error.path)
    if (key !== null && !(key in messages)) {
      messages[key] = error.humanMessage || error.message
    }
  }

  return messages
}

