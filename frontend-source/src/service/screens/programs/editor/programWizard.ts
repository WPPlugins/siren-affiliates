import type { EditorStep } from '@service/components/editor/EditorStepBar'
import type { EditorTranslation } from '@service/components/editor/types'
import type { ProgramEditorValues } from './programEditorValues'
import { programSections, type ProgramSectionKey } from './programSections'

export type ProgramWizardStepKey = 'basics' | 'who' | 'links' | 'rules' | 'after' | 'credit' | 'sale' | 'earn' | 'review'

/** One step of the program create wizard. */
export interface ProgramWizardStep extends EditorStep {
  key: ProgramWizardStepKey
  /** The step bar's name for it, an action such as "Choose engagement types". */
  label: string
  /** The step card's heading, such as "What links a customer to a collaborator?". */
  title: string
  /** The noun Review lists it under and its "Change {label}" button names, such as "Links". */
  shortLabel: string
  technicalTerm?: string
  /** The plan the step's controls need, when one does. */
  plan?: 'plus'
  /**
   * The edit screen section whose controls the step draws, or null for
   * Review. "Before a sale" and "After a sale" each draw one half of the
   * edit screen's "Before and after a sale" card (`rules`).
   */
  section: ProgramSectionKey | null
}

/**
 * The create wizard's steps, in order: the seven program sections with
 * "Before and after a sale" split in two, then Review. Every string goes
 * through `translate`. The English labels, which read as actions:
 *
 * - basics: "Set the basics", Review "Basics".
 * - who: "Choose who earns", Review "Who earns".
 * - links: "Choose engagement types", Review "Links".
 * - rules: "Set rules before a sale", titled "Before a sale", the customer
 *   filters, plan plus. Review "Before a sale".
 * - after: "Set rules after a sale", titled "After a sale", auto-approve and
 *   the post-conversion actions. Review "After a sale".
 * - credit: "Choose who gets credit", Review "Credit".
 * - sale: "Choose what counts", Review "Sale parts".
 * - earn: "Set the reward", Review "Earnings".
 * - review: "Review and finish", titled "Review".
 *
 * Every other step's title and technical term are its section's.
 * SaveProgramSetupProgress::STEP_KEYS on the backend mirrors these keys less
 * Review, since Review is never saved.
 */
export function programWizardSteps(i18n: EditorTranslation): ProgramWizardStep[] {
  const { translate } = i18n
  const sections = Object.fromEntries(programSections(i18n).map((section) => [section.key, section]))
  const from = (key: Exclude<ProgramSectionKey, 'rules'>, label: string): ProgramWizardStep => ({
    key,
    label,
    title: sections[key].title,
    shortLabel: sections[key].stepLabel,
    technicalTerm: sections[key].technicalTerm,
    section: key,
  })

  return [
    from('basics', translate('Set the basics')),
    from('who', translate('Choose who earns')),
    from('links', translate('Choose engagement types')),
    {
      key: 'rules',
      label: translate('Set rules before a sale'),
      title: translate('Before a sale'),
      shortLabel: translate('Before a sale'),
      technicalTerm: translate('Customer filters'),
      plan: 'plus',
      section: 'rules',
    },
    {
      key: 'after',
      label: translate('Set rules after a sale'),
      title: translate('After a sale'),
      shortLabel: translate('After a sale'),
      technicalTerm: translate('Auto-approve and post-conversion actions'),
      section: 'rules',
    },
    from('credit', translate('Choose who gets credit')),
    from('sale', translate('Choose what counts')),
    from('earn', translate('Set the reward')),
    { key: 'review', label: translate('Review and finish'), title: translate('Review'), shortLabel: translate('Review'), section: null },
  ]
}

/** The steps that may be passed with their defaults ("Use the defaults"). */
export const DEFAULTABLE_STEPS: ProgramWizardStepKey[] = ['who', 'rules', 'after', 'credit', 'sale']

/**
 * Whether a step is done. A step is done when the draft has been through it
 * (`setupProgress` holds it) and what the step requires is set:
 *
 * - basics: a name and a currency.
 * - links: at least one engagement type on.
 * - earn: an incentive type and the amount it needs (a percent for
 *   `saleTransactionPercentage`, a payout for the fixed types, none for `leadFixed`).
 * - who, rules, after, credit, sale: nothing beyond being passed, since their defaults are valid.
 * - review: never done. Finishing the wizard makes the program live instead.
 */
export function isStepDone(step: ProgramWizardStepKey, values: ProgramEditorValues): boolean {
  if (step === 'review' || !values.setupProgress.includes(step)) {
    return false
  }

  switch (step) {
    case 'basics':
      return values.name.trim() !== '' && values.units !== ''
    case 'links':
      return Object.values(values.engagementTypes).some((type) => type.enabled)
    case 'earn':
      return incentiveAmountSet(values)
    default:
      return true
  }
}

function incentiveAmountSet(values: ProgramEditorValues): boolean {
  const { incentiveType, incentiveConfig } = values
  const isSet = (amount: number | undefined) => typeof amount === 'number' && Number.isFinite(amount)

  switch (incentiveType) {
    case '':
      return false
    case 'leadFixed':
      return true
    case 'saleTransactionPercentage':
      return isSet(incentiveConfig.transactionPercent)
    case 'saleFixedPerTransaction':
      return isSet(incentiveConfig.payoutPerTransaction)
    case 'saleFixedPerProduct':
      return isSet(incentiveConfig.payoutPerProduct)
    default:
      return true
  }
}

const SECTION_ORDER: ProgramWizardStepKey[] = ['basics', 'who', 'links', 'rules', 'after', 'credit', 'sale', 'earn']

/**
 * How far a draft's setup has come, for the programs list row's
 * translate("Setup isn't finished, {done} of {total} steps done"), "Setup
 * isn't finished, 3 of 8 steps done". Counts the eight steps before
 * Review with `isStepDone`, never Review, so `done` reaches `total` (8) once
 * every one is done and only Review is left.
 */
export function sectionsDone(values: ProgramEditorValues): { done: number; total: number } {
  return { done: SECTION_ORDER.filter((step) => isStepDone(step, values)).length, total: SECTION_ORDER.length }
}

/**
 * The step "Continue setup" opens: the first step, in order, that is not
 * done. Review when every other step is done.
 */
export function firstUnfinishedStep(values: ProgramEditorValues): ProgramWizardStepKey {
  return SECTION_ORDER.find((step) => !isStepDone(step, values)) ?? 'review'
}

/**
 * The step keys to save as `setupProgress` after leaving `step`: the saved
 * ones plus `step`, each once, in wizard order. Review is never added, so
 * every key is one of SaveProgramSetupProgress::STEP_KEYS.
 */
export function progressAfterLeaving(step: ProgramWizardStepKey, values: ProgramEditorValues): ProgramWizardStepKey[] {
  return SECTION_ORDER.filter((key) => key === step || values.setupProgress.includes(key))
}

/**
 * Maps the server's `missing` keys from a refused finish (ProgramReadinessService)
 * to the first wizard step that sets one of them, so the wizard can open it.
 * `name` and `units` map to basics, `engagementTypes...` to links,
 * `incentiveResolverType` to credit, and `incentiveType` and
 * `incentiveTypeArgs...` to earn. Unknown keys map to basics.
 */
export function stepForMissing(missing: string[]): ProgramWizardStepKey {
  const steps = missing.map(stepForKey)

  return SECTION_ORDER.find((step) => steps.includes(step)) ?? 'basics'
}

function stepForKey(key: string): ProgramWizardStepKey {
  if (key === 'engagementTypes' || key.startsWith('engagementTypes.')) {
    return 'links'
  }
  if (key === 'incentiveResolverType') {
    return 'credit'
  }
  if (key === 'incentiveType' || key === 'incentiveTypeArgs' || key.startsWith('incentiveTypeArgs.')) {
    return 'earn'
  }

  return 'basics'
}
