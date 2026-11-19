import type { ReactNode } from 'react'
import { flushSync } from 'react-dom'
import { StepsNeedingAnswer, useStepsNeedingAnswer } from '@service/components/editor/stepsNeedingAnswer'
import type { ImportScreen } from '@service/screens/csv-import'
import { Button } from '@service/components/ui'
import { EditorSectionCard } from '@service/components/editor/EditorSectionCard'
import { EditorStepBar } from '@service/components/editor/EditorStepBar'
import { EditorFooterBar } from '@service/components/editor/FieldGrid'
import { WizardStepHeading } from '@service/components/editor/WizardLayout'
import { fill, useTranslation } from '@service/i18n'
import type { FormRequirement } from '@service/utils/form-requirements'

export interface CsvWizardScreenProps {
  /** The screen CsvImport hands to `renderScreen`. */
  screen: ImportScreen
  /** Every step's title in order, which CsvImport exports for the step bar. */
  titles: string[]
  /** Cancel's target, such as the Import screen's upload view. Without it the footer has no Cancel. */
  onCancel?: () => void
}

/** The step heading for each CSV screen: what the person does there. The card keeps the screen's own title. */
export function csvStepAction(key: string, translate: (text: string) => string): string {
  switch (key) {
    case 'upload':
      return translate('Upload your list')
    case 'type':
      return translate('Choose what the file holds')
    case 'map':
      return translate('Match your columns')
    case 'choose':
      return translate('Choose what they get')
    case 'preview':
      return translate('Check your list')
    default:
      return translate('See how the import went')
  }
}

/**
 * The card's title under the step heading. Where the screen's own title
 * repeats the heading, the card takes a noun instead, as the program wizard
 * pairs "Set the basics" with "Basics": "Columns", "Your list", "What they
 * get", "Your file".
 */
export function csvCardTitle(key: string, title: string, translate: (text: string) => string): string {
  if (title.trim().toLowerCase() !== csvStepAction(key, translate).trim().toLowerCase()) return title
  switch (key) {
    case 'map':
      return translate('Columns')
    case 'preview':
      return translate('Your list')
    case 'choose':
      return translate('What they get')
    case 'upload':
      return translate('Your file')
    default:
      return title
  }
}

/** The line a row need's key names, such as 3 for "row:row-3". */
function rowLine(key: string): string {
  return key.replace(/^row:/, '').replace(/^row-/, '')
}

/**
 * The footer's live message once a press found something to fix on "Check
 * your list". It names the rows and never counts steps: "Fix or drop row
 * 3." for one row, "Fix or drop the 3 highlighted rows." for several, then
 * ", then turn off the invitation email." when that needs it too. Any other
 * single need reads its own message with a period. Before a press, or with
 * nothing missing, it reads ''.
 */
export function csvNeedsMessage(missing: FormRequirement[], pressed: boolean, translate: (text: string) => string): string {
  if (!pressed || missing.length === 0) return ''
  const rows = missing.filter((need) => need.key.startsWith('row:'))
  const others = missing.filter((need) => !need.key.startsWith('row:'))
  const rowsPart =
    rows.length === 1
      ? fill(translate('Fix or drop row {line}'), { line: rowLine(rows[0].key) })
      : rows.length > 1
        ? fill(translate('Fix or drop the {count} highlighted rows'), { count: rows.length })
        : ''
  const emails = others.some((need) => need.key === 'emails')
  if (rowsPart !== '' && emails && others.length === 1) return fill(translate('{rows}, then turn off the invitation email.'), { rows: rowsPart })
  if (rowsPart !== '' && others.length === 0) return `${rowsPart}.`
  if (rowsPart === '' && others.length === 1) return `${others[0].message}.`
  return translate('Fix each highlighted place.')
}

/** The step bar's key for the step at a position, counting from one. */
export function csvStepKey(position: number): string {
  return `csv-step-${position}`
}

/**
 * Draws one collaborator CSV import screen in the recipe import wizard's
 * chrome. CsvImport keeps its own steps, apply, import key and source, and
 * needs no edit beyond exporting its step titles.
 *
 * EditorStepBar (navigation "Recipe import steps") lists `titles`, with the
 * current one at `screen.position` of `screen.total`. WizardStepHeading
 * under it gives the step's number and what the person does there, from
 * `csvStepAction`, such as "Choose what the file holds". An
 * EditorSectionCard in the `step` variant holds `screen.body` under
 * `csvCardTitle`, which never repeats the heading. EditorFooterBar draws
 * Back from `screen.back`, the primary button from `screen.primary`, and a
 * ghost Cancel from `onCancel` on every screen before the result, pinned to
 * the bottom of a tall window as the recipe wizard's is.
 *
 * While the primary action lists `needs` (packet B2b), its button stays
 * pressable with `aria-disabled`, as the recipe wizard's are. A press marks
 * each place through `showNeeds()`, takes the person to the first with
 * `needs.press()`, and never runs the action. The footer then names the
 * rows, from `csvNeedsMessage`. With no needs it keeps
 * `disabled` as the import sets it.
 */
export function CsvWizardScreen({ screen, titles, onCancel }: CsvWizardScreenProps): ReactNode {
  const { translate } = useTranslation()
  const steps = titles.map((title, i) => ({ key: csvStepKey(i + 1), label: title }))
  const done = steps.slice(0, screen.position - 1).map((step) => step.key)
  const back = screen.back
  // Once the import ran there is nothing left to cancel.
  const cancel = screen.key === 'result' ? undefined : onCancel
  const needs = useStepsNeedingAnswer()
  const primary = screen.primary
  const missing = primary?.needs ?? []
  const blocked = missing.length > 0

  const press = () => {
    if (!primary) return
    if (blocked) {
      // The marks render before the press looks for the first of them.
      flushSync(() => primary.showNeeds?.())
      needs.press(missing)
      return
    }
    void primary.onClick()
  }

  return (
    <div className="flex flex-1 flex-col gap-3">
      <EditorStepBar
        label={translate('Recipe import steps')}
        steps={steps}
        current={csvStepKey(screen.position)}
        done={done}
        numbersOnly
        onSelect={(key) => {
          // CsvImport moves one step at a time, so only the step before is in reach.
          if (back && key === csvStepKey(screen.position - 1)) back()
          return false
        }}
      />
      {/* The screen itself, apart from the bar, which names every step. */}
      <div className="flex flex-1 flex-col gap-4" data-testid={`import-screen-${screen.key}`}>
        <WizardStepHeading number={screen.position} total={screen.total} label={csvStepAction(screen.key, translate)} />

        <EditorSectionCard id={`csv-${screen.key}`} title={csvCardTitle(screen.key, screen.title, translate)} summary="" open onOpenChange={() => {}} variant="step">
          {screen.body}
        </EditorSectionCard>

        {back || screen.primary || cancel ? (
          <EditorFooterBar data-testid="csv-wizard-footer">
            {back ? (
              <Button type="button" variant="outline" onClick={back}>
                {translate('Back')}
              </Button>
            ) : null}
            {primary ? (
              <Button
                type="button"
                disabled={blocked ? false : primary.disabled}
                aria-disabled={blocked || undefined}
                className={blocked ? 'opacity-60' : undefined}
                onClick={press}
              >
                {primary.label}
              </Button>
            ) : null}
            {cancel ? (
              <Button type="button" variant="ghost" onClick={cancel}>
                {translate('Cancel')}
              </Button>
            ) : null}
            <StepsNeedingAnswer message={csvNeedsMessage(missing, needs.message(missing) !== '', translate)} />
          </EditorFooterBar>
        ) : null}
      </div>
    </div>
  )
}
