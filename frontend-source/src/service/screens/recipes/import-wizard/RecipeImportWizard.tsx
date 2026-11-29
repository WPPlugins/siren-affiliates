import { useEffect, useId, useRef, useState, type ReactNode } from 'react'
import { flushSync } from 'react-dom'
import type { ProgramStatus } from '@core/types/program'
import type { ImportJobSnapshot, PreviewSection, RecipeData, RecipeVariablePreview } from '@service/api/recipes'
import { EditorSectionCard } from '@service/components/editor/EditorSectionCard'
import { EditorStepBar } from '@service/components/editor/EditorStepBar'
import { EditorFooterBar } from '@service/components/editor/FieldGrid'
import { StepExplainerCard, WizardStepHeading } from '@service/components/editor/WizardLayout'
import { StepsNeedingAnswer, useStepsNeedingAnswer } from '@service/components/editor/stepsNeedingAnswer'
import { useLeavePageWarning } from '@service/components/editor/useLeavePageWarning'
import { importStepDocs } from '@service/components/help/wizard-step-docs'
import {
  Button,
  Card,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@service/components/ui'
import { fill, useTranslation } from '@service/i18n'
import { enrollerSectionNouns, enrollerSwitchLine } from '@service/screens/enrollers/recipeEnrollers'
import { ProgramStatusBadge } from '@service/screens/programs/ProgramStatusBadge'
import { useRecipeImportStore } from '@service/stores/recipes'
import {
  errorsByVariable,
  importNeedsMessage,
  importRequirements,
  importStepDone,
  providesRecordType,
  recipeImportSteps,
  recordNeedSentences,
  stepForErrors,
  variableCardTargetId,
  type RecipeImportStepKey,
  type RecipeKeyName,
} from './importWizardSteps'
import { programStatusNote, RecipeVariablesStep } from './RecipeVariablesStep'
import { RecipeCustomizeStep } from './RecipeCustomizeStep'
import { RecipeAddonsStep, WithheldAddons } from './RecipeAddonsStep'
import { CreatedDistributors } from './CreatedDistributors'
import { stepForCatalogRefusal, useCatalogCustomization, valueLine, type CatalogCustomization } from './useCatalogCustomization'
import type { FormRequirement } from '@service/utils/form-requirements'

export interface RecipeImportWizardProps {
  /** Called with the job once "Import recipe" succeeds. The screen opens its detail page. */
  onImported: (snapshot: ImportJobSnapshot) => void
  /**
   * Cancel's target. The Import screen passes a reset back to its upload
   * view. Cloud's RecipeStartScreen passes "Choose another program".
   */
  onCancel: () => void
}

/**
 * The recipe import wizard, built on the program wizard's tooling as main
 * has it after pull request 1169, laid out as pull request 1186 lays out the
 * program wizard: EditorStepBar across the top (navigation name "Recipe
 * import steps", `done` from `importStepDone`), WizardStepHeading, the
 * step's StepExplainerCard right under it, the step, and EditorFooterBar
 * with Back, Continue and Cancel, pinned to the bottom of a tall window.
 * With one step, which is every recipe without variables or catalog
 * values, the step bar, the heading and the explainer are hidden. The
 * recipe's name belongs to the page, which titles itself "Import {name}".
 *
 * It reads the recipe, preview, answers, names and errors from
 * `useRecipeImportStore`, and takes its steps from `recipeImportSteps`.
 *
 * The records step holds one card per variable, then "What this recipe
 * adds", a closed EditorSectionCard whose summary lists what the import
 * creates and which opens to the same rows as Review's "Siren creates".
 *
 * Missing answers follow main's needs pattern (`useStepsNeedingAnswer`):
 * Continue and "Import recipe" stay pressable and at full strength while
 * anything is missing, with no `aria-disabled`, so the button keeps its
 * contrast and a screen reader never calls a working button unavailable.
 * Only an import or check in flight truly disables them. A press calls
 * `needs.press()`, which takes the person to the first highlighted card.
 * From Review, a press first opens the step that needs it. The footer's
 * live message names the thing, "Choose a program for Dealer program.", or
 * reads "Make a choice on each highlighted card." for two or more. It never
 * counts steps.
 *
 * Review is one card with no title of its own, since the step heading
 * names it. Its groups follow the steps: a catalog recipe's "Your values"
 * and "Add-ons", each row with "Change values" or "Change add-ons", then
 * "Siren creates", a row per preview section such as "Programs: Dealers",
 * and a row per distributor, "A distributor: Dealer bonus", with what it
 * pays in the editor's words (see CreatedRows), then "Siren links it to", a
 * row per variable with the chosen record, its status and a "Change
 * program" button, and "Siren changes
 * nothing else about the programs you chose.". No group shows a count, a
 * readiness label or the preview's raw details. The button reads "Import
 * recipe" and, while the store is applying, "Importing...", with the wizard
 * still mounted.
 *
 * It calls the store's `approve`. When a refusal comes back, the store is
 * 'ready' again with `errors`, and the wizard opens `stepForErrors(errors)`
 * with each message on its card, then puts focus on the first refused
 * card's button. `useLeavePageWarning` is on once any answer is held.
 *
 * A catalog recipe (packet B1) adds Customize the recipe and Choose add-ons
 * first, from the store's `catalogEntry`. Choose add-ons comes only with an
 * add-on on offer. An add-on held back because the program comes from a
 * choice is named in one muted line on the add-ons step, or under Customize
 * without one, or under "Siren creates" on Review without either.
 *
 * Cards and the footer show what is missing only after a press on the step
 * in view. A move between steps that passed its checks, forward or back,
 * arrives plain. A press that finds something missing, and a refusal, open
 * their step already marked. Leaving the last catalog step forward
 * builds the customized recipe and, when it changed, previews it again with
 * `reviseRecipe` while Continue reads "Checking...". A refusal on a value
 * comes back to that value, with focus on it. The import sends the recipe
 * the server checked.
 *
 * ImportRecipeScreen renders it for the store's 'ready' and 'applying'
 * steps, in place of ReadyView and the applying spinner (packet F4).
 */
export function RecipeImportWizard({ onImported, onCancel }: RecipeImportWizardProps): ReactNode {
  const i18n = useTranslation()
  const { translate } = i18n
  const recipe = useRecipeImportStore((state) => state.recipe)
  const preview = useRecipeImportStore((state) => state.preview)
  const answers = useRecipeImportStore((state) => state.answers)
  const answerNames = useRecipeImportStore((state) => state.answerNames)
  const answerStatuses = useRecipeImportStore((state) => state.answerStatuses)
  const errors = useRecipeImportStore((state) => state.errors)
  const storeStep = useRecipeImportStore((state) => state.step)
  const approve = useRecipeImportStore((state) => state.approve)
  const setAnswer = useRecipeImportStore((state) => state.setAnswer)
  const catalogEntry = useRecipeImportStore((state) => state.catalogEntry)
  const revising = useRecipeImportStore((state) => state.revising)
  const reviseRecipe = useRecipeImportStore((state) => state.reviseRecipe)
  const catalog = useCatalogCustomization(catalogEntry, translate)

  const stepInput = { customizableFieldCount: catalog.fields.length, addonCount: catalog.addons.length }
  const steps = recipeImportSteps({ recipe, preview, ...stepInput }, i18n)
  const [stepKey, setStepKey] = useState<RecipeImportStepKey>(steps[0].key)
  const index = Math.max(0, steps.findIndex((entry) => entry.key === stepKey))
  const current = steps[index]
  const variables = preview?.variables ?? []
  const applying = storeStep === 'applying'

  const needs = useStepsNeedingAnswer()
  // The cards stay plain until a press finds something missing.
  const [pressed, setPressed] = useState(false)
  // Set when a refusal opens a step, so focus follows once that step renders.
  const [focusNeeds, setFocusNeeds] = useState(false)
  // The kinds of record the site has none of, which the records cards report.
  const [emptyTypes, setEmptyTypes] = useState<string[]>([])
  const [imported, setImported] = useState(false)
  const warning = useLeavePageWarning(Object.keys(answers).length > 0 && !imported)

  // A refusal opens the step that fixes it. Each message stays on its card
  // until the person changes that answer.
  const [refusedAnswers, setRefusedAnswers] = useState<Record<string, number>>({})
  const answersRef = useRef(answers)
  answersRef.current = answers
  useEffect(() => {
    const target = stepForErrors(errors)
    if (target === null) return
    setRefusedAnswers({ ...answersRef.current })
    setPressed(true)
    setFocusNeeds(true)
    setStepKey((now) => (steps.some((entry) => entry.key === target) ? target : now))
    // eslint-disable-next-line react-hooks/exhaustive-deps -- Only a new refusal moves the person.
  }, [errors])
  const refusals = Object.fromEntries(
    Object.entries(errorsByVariable(errors)).filter(([key]) => answers[key] === refusedAnswers[key]),
  )
  // A refused answer needs another pick, so its card asks for one and
  // Continue takes the person there, as for a missing answer.
  const recordRequirements = [
    ...importRequirements(variables, answers, i18n, emptyTypes),
    ...variables
      .filter((variable) => refusals[variable.key] !== undefined && answers[variable.key])
      .map((variable) => ({
        key: `variable:${variable.key}`,
        message: variable.type === 'programGroup' ? translate('Choose another program group') : translate('Choose another program'),
        targetId: variableCardTargetId(variable.key),
      })),
  ]
  const needsOf = (key: RecipeImportStepKey): FormRequirement[] =>
    key === 'records' ? recordRequirements : key === 'customize' ? catalog.needs.customize : key === 'addons' ? catalog.needs.addons : []
  const requirements = steps.flatMap((entry) => needsOf(entry.key))
  // After a refusal opens a step, focus goes to the first card it marked.
  useEffect(() => {
    if (!focusNeeds) return
    setFocusNeeds(false)
    needs.press(needsOf(current.key))
    // eslint-disable-next-line react-hooks/exhaustive-deps -- Runs once per refusal, after the step it opened renders.
  }, [focusNeeds, current.key])

  /** Shows what is missing on a step and takes the person to its first card. */
  const showMissing = (key: RecipeImportStepKey) => {
    flushSync(() => {
      setStepKey(key)
      setPressed(true)
    })
    needs.press(needsOf(key))
  }

  const lastCatalogIndex = steps.reduce((last, entry, i) => (entry.key === 'customize' || entry.key === 'addons' ? i : last), -1)

  const goTo = async (target: RecipeImportStepKey) => {
    if (target === stepKey || applying || revising) return
    const targetIndex = steps.findIndex((entry) => entry.key === target)
    if (targetIndex > index) {
      // Moving on needs every answer on the way. Going back never does.
      const short = steps.slice(index, targetIndex).find((entry) => needsOf(entry.key).length > 0)
      if (short) {
        showMissing(short.key)
        return
      }
      // Leaving the catalog steps checks the recipe as the person customized it.
      if (index <= lastCatalogIndex && targetIndex > lastCatalogIndex) {
        const built = catalog.build()
        if (built && JSON.stringify(built) !== JSON.stringify(recipe)) {
          const accepted = await reviseRecipe(built)
          if (!accepted) {
            const refusal = useRecipeImportStore.getState().errors
            catalog.recordRefusal(refusal)
            const back = stepForCatalogRefusal(refusal, steps.some((entry) => entry.key === 'customize'), steps.some((entry) => entry.key === 'addons'))
            setPressed(true)
            setFocusNeeds(true)
            if (back) setStepKey(back)
            return
          }
          catalog.clearRefusal()
          // The new preview may ask for other records, so the target may have gone.
          const revised = useRecipeImportStore.getState()
          const now = recipeImportSteps({ recipe: revised.recipe, preview: revised.preview, ...stepInput }, i18n)
          setPressed(false)
          setStepKey(now.some((entry) => entry.key === target) ? target : 'review')
          return
        }
      }
    }
    // A step shows its prompts only after a press on it, so a move that passed its checks arrives plain.
    setPressed(false)
    setStepKey(target)
  }

  const runImport = async () => {
    if (applying) return
    if (requirements.length > 0) {
      const short = steps.find((entry) => needsOf(entry.key).length > 0)
      if (short) showMissing(short.key)
      return
    }
    const snapshot = await approve()
    if (snapshot) {
      // Drop the leave warning before the screen moves to the import's page.
      flushSync(() => setImported(true))
      onImported(snapshot)
    }
  }

  const docs = importStepDocs(i18n)
  const multiStep = steps.length > 1
  const onReview = current.key === 'review'
  const shownRequirements = pressed ? requirements : []
  // The footer speaks of what the press looked at: this step, or every step from Review.
  const footerRequirements = onReview ? requirements : needsOf(current.key)
  // The footer speaks only after a press on this step, as the cards do.
  const footerMessage =
    !pressed || needs.message(footerRequirements) === ''
      ? ''
      : importNeedsMessage(
          footerRequirements,
          { ...recordNeedSentences(variables, { refused: Object.keys(refusals), emptyTypes }, i18n), ...catalog.sentences },
          i18n,
        )
  const asksPrograms = variables.some((variable) => variable.type === 'program')
  // An add-on held back is named on the add-ons step, or on Customize when there is no add-ons step, or on Review when there is neither.
  const withheldShownOn = catalog.withheld.length === 0 || catalog.addons.length > 0 ? null : catalog.fields.length > 0 ? 'customize' : 'review'
  // A program limit names a variable by the record chosen for it, and by the variable's name before one is chosen.
  const keyName: RecipeKeyName = (kind, key) => {
    const variable = recipe?.variables?.[key]
    if (variable && variable.type === (kind === 'programs' ? 'program' : 'programGroup')) return answers[key] ? (answerNames[key] ?? '') : variable.name
    return (kind === 'programs' ? recipe?.programs?.[key]?.name : recipe?.programGroups?.[key]?.name) ?? null
  }
  const asksGroups = variables.some((variable) => variable.type === 'programGroup')

  const explainer =
    current.key === 'customize' || (current.key === 'addons' && catalog.addons.length > 0)
      ? current.key
      : current.key === 'addons'
        ? null
        : variables.length > 0
          ? current.key === 'records' ? 'records' : 'review'
          : null

  const stepBody =
    current.key === 'customize' ? (
      <div className="space-y-3">
        {catalog.otherErrors.length > 0 ? (
          <ul role="alert" className="space-y-2">
            {catalog.otherErrors.map((error) => (
              <li key={`${error.path}-${error.message}`} className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm">
                {error.humanMessage ?? error.message}
              </li>
            ))}
          </ul>
        ) : null}
        <RecipeCustomizeStep fields={catalog.fields} values={catalog.values} errors={catalog.fieldErrors} missing={shownRequirements} onChange={catalog.setValue} />
        {/* With no add-on on offer there is no add-ons step, so Customize says why one is held back. */}
        {withheldShownOn === 'customize' ? <WithheldAddons catalog={catalog} /> : null}
      </div>
    ) : current.key === 'addons' ? (
      <RecipeAddonsStep catalog={catalog} missing={shownRequirements} />
    ) : current.key === 'records' ? (
      <div className="space-y-3">
        <RecipeVariablesStep
          variables={variables}
          answers={answers}
          answerNames={answerNames}
          answerStatuses={answerStatuses}
          missing={shownRequirements}
          errors={refusals}
          onAnswer={setAnswer}
          onEmptyChange={(type, empty) => setEmptyTypes((now) => (empty ? (now.includes(type) ? now : [...now, type]) : now.filter((each) => each !== type)))}
        />
        {preview && preview.sections.length > 0 ? <RecipeContents sections={preview.sections} recipe={recipe} keyName={keyName} /> : null}
      </div>
    ) : (
      <Card id="sec-review" className="space-y-5 px-4 py-4">
          <CatalogReviewRows catalog={catalog} disabled={applying} onChange={(key) => void goTo(key)} />
          <section className="space-y-2" aria-labelledby="review-creates">
            <h3 id="review-creates" className="text-sm font-semibold">
              {translate('Siren creates')}
            </h3>
            {preview && preview.sections.length > 0 ? (
              <CreatedRows sections={preview.sections} recipe={recipe} keyName={keyName} />
            ) : (
              <p className="text-sm text-muted-foreground">{translate('This recipe adds nothing to your account.')}</p>
            )}
            {withheldShownOn === 'review' ? <WithheldAddons catalog={catalog} /> : null}
          </section>
          {variables.length > 0 ? (
            <section className="space-y-2" aria-labelledby="review-links">
              <h3 id="review-links" className="text-sm font-semibold">
                {translate('Siren links it to')}
              </h3>
              <ul className="divide-y rounded-md border">
                {variables.map((variable) => (
                  <ReviewAnswerRow
                    key={variable.key}
                    variable={variable}
                    name={answers[variable.key] ? (answerNames[variable.key] ?? `#${answers[variable.key]}`) : undefined}
                    status={answers[variable.key] ? answerStatuses[variable.key] : undefined}
                    disabled={applying}
                    onChange={() => void goTo('records')}
                    onUnknown={onCancel}
                  />
                ))}
              </ul>
              <p className="text-sm text-muted-foreground">
                {asksPrograms && asksGroups
                  ? translate('Siren changes nothing else about the programs and groups you chose.')
                  : asksGroups
                    ? translate('Siren changes nothing else about the program groups you chose.')
                    : translate('Siren changes nothing else about the programs you chose.')}
              </p>
            </section>
          ) : null}
      </Card>
    )

  return (
    <div className="flex flex-1 flex-col gap-4">
      {multiStep ? (
        <div className="space-y-3">
          <EditorStepBar
            label={translate('Recipe import steps')}
            steps={steps.map((entry) => ({ key: entry.key, label: entry.label }))}
            current={current.key}
            done={steps
              .filter((entry, i) =>
                entry.key === 'customize' || entry.key === 'addons'
                  ? i < index
                  : entry.key !== current.key && importStepDone(entry.key, variables, answers),
              )
              .map((entry) => entry.key)}
            numbersOnly
            onSelect={(key) => {
              void goTo(key as RecipeImportStepKey)
              return false
            }}
          />
          <WizardStepHeading number={index + 1} total={steps.length} label={current.label} />
          {/* The records and review explainers speak of the records chosen, so a recipe that asks for none goes without. */}
          {explainer ? <StepExplainerCard doc={docs[explainer]} onLearnMore={() => {}} /> : null}
        </div>
      ) : null}

      <div className="min-w-0 space-y-4">{stepBody}</div>

      <EditorFooterBar>
        {index > 0 ? (
          <Button type="button" variant="outline" disabled={applying || revising} onClick={() => void goTo(steps[index - 1].key)}>
            {translate('Back')}
          </Button>
        ) : null}
        {onReview ? (
          <Button
            type="button"
            disabled={applying}
            onClick={() => void runImport()}
          >
            {applying ? translate('Importing...') : translate('Import recipe')}
          </Button>
        ) : (
          <Button
            type="button"
            disabled={revising}
            onClick={() => void goTo(steps[index + 1].key)}
          >
            {revising ? translate('Checking...') : translate('Continue')}
          </Button>
        )}
        <Button type="button" variant="ghost" disabled={applying || revising} onClick={onCancel}>
          {translate('Cancel')}
        </Button>
        <StepsNeedingAnswer message={footerMessage} />
      </EditorFooterBar>

      <Dialog open={warning.confirming} onOpenChange={(isOpen) => !isOpen && warning.stay()}>
        <DialogContent role="alertdialog">
          <DialogHeader>
            <DialogTitle>{translate('Leave without importing?')}</DialogTitle>
            <DialogDescription>{translate('If you leave now, Siren forgets the programs you chose.')}</DialogDescription>
          </DialogHeader>
          <DialogFooter className="flex-col gap-2 sm:flex-row sm:gap-0">
            <Button type="button" variant="outline" onClick={warning.stay}>
              {translate('Stay')}
            </Button>
            <Button type="button" onClick={warning.leave}>
              {translate('Leave')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}

/**
 * Review's catalog groups, in step order. "Your values" has one row per
 * value, "Bonus rate: 8%", each with "Change values". "Add-ons" has
 * "Collaborator group: on" per add-on turned on and a row per add-on value,
 * each with "Change add-ons". Each button's name adds its row, such as
 * "Change values for Bonus rate".
 */
function CatalogReviewRows({ catalog, disabled, onChange }: { catalog: CatalogCustomization; disabled: boolean; onChange: (key: RecipeImportStepKey) => void }): ReactNode {
  const { translate } = useTranslation()
  const valueRows = catalog.fields.map((field) => ({
    key: `field:${field.path}`,
    name: translate(field.label),
    line: fill(translate('{label}: {value}'), { label: translate(field.label), value: valueLine(field, catalog.values[field.path]) }),
  }))
  const addonRows = catalog.chosen.flatMap((addon) => [
    { key: `addon:${addon.key}`, name: addon.label, line: fill(translate('{addon}: on'), { addon: addon.label }) },
    ...(addon.fields ?? []).map((field) => ({
      key: `field:${field.path}`,
      name: translate(field.label),
      line: fill(translate('{label}: {value}'), { label: translate(field.label), value: valueLine(field, catalog.addonValues[field.path]) }),
    })),
  ])

  return (
    <>
      {valueRows.length > 0 ? (
        <section className="space-y-2" aria-labelledby="review-values">
          <h3 id="review-values" className="text-sm font-semibold">
            {translate('Your values')}
          </h3>
          <ul className="divide-y rounded-md border">
            {valueRows.map((row) => (
              <ReviewRow key={row.key} line={row.line} action={translate('Change values')} name={row.name} disabled={disabled} onChange={() => onChange('customize')} />
            ))}
          </ul>
        </section>
      ) : null}
      {addonRows.length > 0 ? (
        <section className="space-y-2" aria-labelledby="review-addons">
          <h3 id="review-addons" className="text-sm font-semibold">
            {translate('Add-ons')}
          </h3>
          <ul className="divide-y rounded-md border">
            {addonRows.map((row) => (
              <ReviewRow key={row.key} line={row.line} action={translate('Change add-ons')} name={row.name} disabled={disabled} onChange={() => onChange('addons')} />
            ))}
          </ul>
        </section>
      ) : null}
    </>
  )
}

/** One Review row: a line and a button whose name starts with its text and adds the row, "Change values for Bonus rate". */
function ReviewRow({ line, action, name, disabled, onChange }: { line: string; action: string; name: string; disabled: boolean; onChange: () => void }): ReactNode {
  const { translate } = useTranslation()

  return (
    <li className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between">
      <p className="min-w-0 break-words text-sm font-medium">{line}</p>
      <Button
        type="button"
        variant="outline"
        size="sm"
        className="w-full shrink-0 sm:w-auto"
        disabled={disabled}
        aria-label={fill(translate('{action} for {name}'), { action, name })}
        onClick={onChange}
      >
        {action}
      </Button>
    </li>
  )
}

/**
 * One row per preview section, as Review's "Siren creates" and the records
 * step's "What this recipe adds" list them. Where the plan ships
 * distributors, the distributors section has a row per distributor in the
 * recipe, with what it pays in the editor's words (CreatedDistributors).
 * The free plugin keeps the section's one row, since its server makes no
 * distributor.
 */
function CreatedRows({ sections, recipe, keyName }: { sections: PreviewSection[]; recipe: RecipeData | null; keyName: RecipeKeyName }): ReactNode {
  const i18n = useTranslation()
  const distributors = import.meta.env.FEATURE_DISTRIBUTORS ? Object.values(recipe?.distributors ?? {}) : []
  const note = (section: PreviewSection) =>
    section.category !== 'ready' ? <span className="rounded-full border px-2 py-0.5 text-xs text-muted-foreground">{categoryNote(section, i18n.translate)}</span> : null

  return (
    <ul className="divide-y rounded-md border">
      {sections.map((section) =>
        section.type === 'distributors' && distributors.length > 0 ? (
          <CreatedDistributors
            key={`${section.type}:${section.category}`}
            distributors={distributors}
            keyName={keyName}
            lineFor={(name) => createdLine({ ...section, count: 1, samples: [{ key: name, name, meta: [] }] }, i18n)}
            note={note(section)}
          />
        ) : (
          // A section can come twice, once for what will be set up and once for what the import will refuse.
          <li key={`${section.type}:${section.category}`} className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 p-3 text-sm">
            <div className="min-w-0 space-y-0.5">
              <p className="break-words">{createdLine(section, i18n)}</p>
              {enrollerSwitchLine(section, i18n) !== '' && (
                <p className="break-words text-muted-foreground" data-testid="recipe-switch">
                  {enrollerSwitchLine(section, i18n)}
                </p>
              )}
            </div>
            {note(section)}
          </li>
        ),
      )}
    </ul>
  )
}

/**
 * One "Siren links it to" row: the variable's name, then the record chosen
 * with its status, and a way back to change it. A variable of a type this
 * site can't provide offers "Import a different recipe" instead.
 */
function ReviewAnswerRow({
  variable,
  name,
  status,
  disabled,
  onChange,
  onUnknown,
}: {
  variable: RecipeVariablePreview
  name: string | undefined
  status: string | undefined
  disabled: boolean
  onChange: () => void
  onUnknown: () => void
}): ReactNode {
  const { translate } = useTranslation()
  const lineId = useId()
  const known = providesRecordType(variable.type)
  const group = known && variable.type === 'programGroup'
  const note = group ? null : programStatusNote(status, translate)
  const action = !known
    ? translate('Import a different recipe')
    : name === undefined
      ? group ? translate('Choose a program group') : translate('Choose a program')
      : group ? translate('Change program group') : translate('Change program')

  return (
    <li className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between">
      <div id={lineId} className="min-w-0 space-y-0.5 text-sm">
        <p className="font-medium">{variable.name}</p>
        {!known ? (
          <p>{fill(translate("{name}: a kind of record this site can't provide"), { name: variable.name })}</p>
        ) : name === undefined ? (
          <p className="text-muted-foreground">{group ? translate('No program group chosen yet.') : translate('No program chosen yet.')}</p>
        ) : (
          <p className="flex flex-wrap items-center gap-2 break-words">
            {name}
            {status && !group ? <ProgramStatusBadge status={status as ProgramStatus} /> : null}
          </p>
        )}
        {note ? <p className="text-muted-foreground">{note}</p> : null}
      </div>
      <Button
        type="button"
        variant="outline"
        size="sm"
        className="w-full shrink-0 sm:w-auto"
        disabled={disabled}
        aria-describedby={lineId}
        onClick={known ? onChange : onUnknown}
      >
        {action}
      </Button>
    </li>
  )
}

/**
 * "What this recipe adds" on the records step: the house closed card, whose
 * summary lists what the import creates, opening to the same rows Review
 * lists under "Siren creates", with no count, readiness label or raw detail.
 */
function RecipeContents({ sections, recipe, keyName }: { sections: PreviewSection[]; recipe: RecipeData | null; keyName: RecipeKeyName }): ReactNode {
  const i18n = useTranslation()
  const [open, setOpen] = useState(false)

  return (
    <EditorSectionCard
      id="recipe-contents"
      title={i18n.translate('What this recipe adds')}
      summary={sections.map((section) => sectionLine(section, i18n)).join('. ')}
      open={open}
      onOpenChange={setOpen}
      variant="card"
    >
      <CreatedRows sections={sections} recipe={recipe} keyName={keyName} />
    </EditorSectionCard>
  )
}

/** Each kind of section, as one thing and as many, for "Adds a distributor: Dealer bonus". */
const SECTION_NOUNS: Partial<Record<string, [string, string]>> = {
  programs: ['a program', 'programs'],
  programGroups: ['a program group', 'program groups'],
  distributors: ['a distributor', 'distributors'],
  collaboratorGroups: ['a collaborator group', 'collaborator groups'],
  currencies: ['a currency', 'currencies'],
  autofulfillers: ['an automatic payout', 'automatic payouts'],
  collaborators: ['a collaborator', 'collaborators'],
  products: ['a product', 'products'],
  mappings: ['a link to an outside record', 'links to outside records'],
  notifications: ['a notification', 'notifications'],
  customEvents: ['a custom event', 'custom events'],
  // A paid edition's own sections, where it ships them.
  ...enrollerSectionNouns(),
}

/**
 * One line that states what a section adds, never a count headline:
 * "Adds a distributor: Dealer bonus", "Adds programs: Dealers, Retail and 3
 * more", or, for a settings section, "Sets tracking settings".
 */
export function sectionLine(section: PreviewSection, { translate }: { translate: (text: string) => string }): string {
  const nouns = SECTION_NOUNS[section.type]
  if (!nouns) {
    return fill(translate('Sets {label}'), { label: section.label.charAt(0).toLowerCase() + section.label.slice(1) })
  }
  const names = section.samples.map((sample) => sample.name || sample.key)
  const more = section.count - names.length
  const listed = more > 0 ? fill(translate('{names} and {count} more'), { names: names.join(', '), count: more }) : names.join(', ')
  if (section.count === 1) {
    return fill(translate('Adds {noun}: {names}'), { noun: translate(nouns[0]), names: listed })
  }
  return listed === ''
    ? fill(translate('Adds {noun}'), { noun: translate(nouns[1]) })
    : fill(translate('Adds {noun}: {names}'), { noun: translate(nouns[1]), names: listed })
}

/**
 * One "Siren creates" row on Review: `sectionLine` without its verb, "A
 * distributor: Dealer bonus", "Programs: Dealers, Retail and 3 more", or
 * "Tracking settings" for a settings section.
 */
export function createdLine(section: PreviewSection, { translate }: { translate: (text: string) => string }): string {
  const nouns = SECTION_NOUNS[section.type]
  if (!nouns) return section.label
  const names = section.samples.map((sample) => sample.name || sample.key)
  const noun = translate(section.count === 1 ? nouns[0] : nouns[1])
  const capital = noun.charAt(0).toUpperCase() + noun.slice(1)
  if (names.length === 0) return capital
  const more = section.count - names.length
  const listed = more > 0 ? fill(translate('{names} and {count} more'), { names: names.join(', '), count: more }) : names.join(', ')
  return fill(translate('{noun}: {names}'), { noun: capital, names: listed })
}

/** The note beside a section the import won't bring in as it is. */
function categoryNote(section: PreviewSection, translate: (text: string) => string): string {
  if (section.category === 'will-skip') return translate('Skipped on this site')
  if (section.category === 'requires-feature') return translate('Needs a feature this plan lacks')
  return translate('Not recognized')
}
