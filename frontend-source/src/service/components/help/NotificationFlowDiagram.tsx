import { useTranslation } from '@service/i18n'
import { EditorFlow, type EditorFlowSection } from './editor-flow'
import { EditorFlowChart, EditorFlowSummary } from './EditorFlowChart'

interface NotificationFlowDiagramProps {
  /** When the notification goes, as a clause such as "a reward is approved". Empty until a trigger is picked. */
  when?: string
  /** The trigger's settings as phrases, such as "Programs: Referral Program" and "Minimum amount: $25.00". */
  settings?: string[]
  /** Who gets it, such as "the collaborator" or an address. Empty until a recipient is picked. */
  audience?: string
  /** What narrows the recipients, such as "In Referral Program". */
  scope?: string
  /** Each condition as a sentence, such as "Joined less than 30 days ago". */
  conditions?: string[]
  /** The notification's subject as written, merge tags and all. */
  subject?: string
  /** Whether the notification is on. */
  enabled?: boolean
  /** When it sends after the event. A wait of an amount of hours or days changes the line under the chart. */
  timing?: { type: string; args: Record<string, unknown> }
  /** Leaves the Conditions card out, for a notification to an address. */
  hideConditions?: boolean
  /** Scrolls the form to a section when its card is clicked. Without it the cards are only read. */
  onStepClick?: (sectionId: string) => void
  /** The section of the form in view. */
  activeSection?: string | null
  /** Draws cards that need an answer in amber, with their prompt. The editors turn it on. */
  showNeeds?: boolean
  /** Lets every card be selected, though the page draws no section for it. A wizard's Review sets it. */
  anySectionSelectable?: boolean
  /**
   * What a filled-in part still needs, by the form section that sets it, such
   * as `{ recipients: 'Choose at least one record to limit it to' }`. Its card
   * shows the prompt in amber, as the distributor chart does, when
   * `showNeeds` is on.
   */
  needs?: Partial<Record<'trigger' | 'timing' | 'recipients' | 'conditions', string>>
  className?: string
}

/**
 * The workflow chart of one notification, built the way
 * {@see DistributorFlowDiagram} and {@see ProgramFlowDiagram} build theirs and
 * redrawn from the unsaved values as each part is filled in: the trigger
 * with the settings that narrow it, the wait, who gets it, the conditions
 * they must meet, and the subject. A part not yet filled in reads as a card
 * still to answer. A card selects the section of the form it belongs to
 * (`sec-trigger`, `sec-timing`, `sec-recipients`, `sec-conditions` and
 * `sec-content`).
 */
export function NotificationFlowDiagram({
  when = '',
  settings = [],
  audience = '',
  scope = '',
  conditions = [],
  subject = '',
  enabled = true,
  timing,
  hideConditions = false,
  onStepClick,
  activeSection,
  showNeeds,
  anySectionSelectable,
  needs = {},
  className,
}: NotificationFlowDiagramProps) {
  const { translate } = useTranslation()
  const hasEvent = when.trim() !== ''
  const hasAudience = audience.trim() !== ''
  const hasSubject = subject.trim() !== ''

  const amount = Number(timing?.args?.amount)
  const unit = String(timing?.args?.unit ?? '')
  const waits = timing?.type === 'after_delay' && amount > 0 && (unit === 'hours' || unit === 'days')
  const wait = waits ? `${amount} ${amount === 1 ? unit.slice(0, -1) : unit}` : ''

  const section = (key: string, name: string): EditorFlowSection => ({ id: `sec-${key}`, name })

  const flow = new EditorFlow().step({
    id: 'event',
    eyebrow: translate('When'),
    value: needs.trigger ?? (hasEvent ? when : translate('Pick an event')),
    note: !needs.trigger && hasEvent && settings.length > 0 ? settings.join(', ') : undefined,
    unanswered: !hasEvent || Boolean(needs.trigger),
    section: section('trigger', translate('Trigger')),
  })

  flow.step({
    id: 'timing',
    eyebrow: translate('Sends'),
    value: needs.timing ?? (waits ? translate('{wait} after').replace('{wait}', wait) : translate('Right away')),
    unanswered: Boolean(needs.timing),
    section: section('timing', translate('Timing')),
  })

  flow.step({
    id: 'audience',
    eyebrow: translate('To'),
    value: needs.recipients ?? (hasAudience ? audience : translate('Pick who gets it')),
    note: !needs.recipients && hasAudience && scope ? scope : undefined,
    unanswered: !hasAudience || Boolean(needs.recipients),
    section: section('recipients', translate('Recipients')),
  })

  if (!hideConditions) {
    flow.step({
      id: 'conditions',
      eyebrow: translate('Only if'),
      value: needs.conditions ?? (conditions.length > 0 ? conditions.join(', ') : translate('No conditions')),
      unanswered: Boolean(needs.conditions),
      optional: !needs.conditions,
      section: section('conditions', translate('Conditions')),
    })
  }

  flow.step({
    id: 'email',
    eyebrow: translate('With the subject'),
    value: hasSubject ? subject : translate('Write a subject'),
    unanswered: !hasSubject,
    section: section('content', translate('Content')),
  })

  return (
    <EditorFlowChart
      title={translate('How this notification works')}
      flow={flow}
      onStepClick={onStepClick}
      activeSection={activeSection}
      showNeeds={showNeeds}
      anySectionSelectable={anySectionSelectable}
      className={className}
      footer={
        enabled ? (
          <p className="mt-3 border-t pt-3 text-center text-xs text-muted-foreground">
            {waits
              ? translate('This notification is on and sends {wait} after each time the event happens.').replace('{wait}', wait)
              : translate('This notification is on and sends each time the event happens.')}
          </p>
        ) : (
          <EditorFlowSummary>{translate('This notification is off, so it sends nothing.')}</EditorFlowSummary>
        )
      }
    />
  )
}
