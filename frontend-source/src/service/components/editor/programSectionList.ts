import type { EditorSection, EditorTranslation } from './types'

export type ProgramSectionKey = 'basics' | 'who' | 'links' | 'rules' | 'credit' | 'sale' | 'earn'

/**
 * The program editor's sections, in order, with every title, technical term
 * and step label passed through `translate`. The edit screen shows each as a
 * collapsible card and the create wizard as a step, followed by Review. The
 * English source strings, as the canvas names them:
 *
 * - basics: "Basics", step "Basics".
 * - who: "Who can earn from this program?", step "Who earns".
 * - links: "What links a customer to a collaborator?", "Engagement types", step "Links".
 * - rules: "Before and after a sale", "Customer filters, auto-approve and
 *   post-conversion actions", step "Before and after", plan plus.
 * - credit: "When several collaborators helped, who gets the credit?", "Attribution model", step "Credit".
 * - sale: "Which parts of a sale count?", "Commission calculation", step "Sale parts".
 * - earn: "What do they earn?", "Incentive structure", step "Earnings".
 *
 * On the edit screen, Update saves every card at once and shows the toast
 * "Program updated successfully".
 */
export function programSections(i18n: EditorTranslation): EditorSection<ProgramSectionKey>[] {
  const { translate } = i18n

  return [
    { key: 'basics', title: translate('Basics'), stepLabel: translate('Basics') },
    { key: 'who', title: translate('Who can earn from this program?'), stepLabel: translate('Who earns') },
    {
      key: 'links',
      title: translate('What links a customer to a collaborator?'),
      technicalTerm: translate('Engagement types'),
      stepLabel: translate('Links'),
    },
    {
      key: 'rules',
      title: translate('Before and after a sale'),
      technicalTerm: translate('Customer filters, auto-approve and post-conversion actions'),
      stepLabel: translate('Before and after'),
      plan: 'plus',
    },
    {
      key: 'credit',
      title: translate('When several collaborators helped, who gets the credit?'),
      technicalTerm: translate('Attribution model'),
      stepLabel: translate('Credit'),
    },
    {
      key: 'sale',
      title: translate('Which parts of a sale count?'),
      technicalTerm: translate('Commission calculation'),
      stepLabel: translate('Sale parts'),
    },
    {
      key: 'earn',
      title: translate('What do they earn?'),
      technicalTerm: translate('Incentive structure'),
      stepLabel: translate('Earnings'),
    },
  ]
}
