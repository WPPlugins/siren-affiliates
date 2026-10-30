import { cn } from '@service/components/lib/utils'
import { FlowArrow, FlowChart, FlowStep } from './FlowChart'

interface NotificationFlowDiagramProps {
  /** When the email goes, as a clause such as "a reward is approved". Empty until an event is picked. */
  when?: string
  /** Who the email goes to, such as "the collaborator" or an address. Empty until an audience is picked. */
  audience?: string
  /** The email's subject as written, merge tags and all. */
  subject?: string
  /** Whether the notification is on. */
  enabled?: boolean
  /** Called when a step is clicked, with "event", "audience" or "email". */
  onStepClick?: (step: 'event' | 'audience' | 'email') => void
  className?: string
}

/**
 * The workflow chart of one notification: the event that triggers it, who
 * it emails, and the email itself. It updates as the merchant picks each
 * part, and a part not yet picked reads as a step still to answer.
 */
export function NotificationFlowDiagram({
  when = '',
  audience = '',
  subject = '',
  enabled = true,
  onStepClick,
  className,
}: NotificationFlowDiagramProps) {
  const hasEvent = when.trim() !== ''
  const hasAudience = audience.trim() !== ''
  const hasSubject = subject.trim() !== ''

  return (
    <FlowChart
      title="How this notification works"
      label="How this notification works"
      className={className}
      footer={
        <div
          className={cn(
            'mt-4 pt-3 border-t text-xs text-center',
            enabled ? 'text-muted-foreground' : 'text-amber-700 dark:text-amber-400'
          )}
        >
          {enabled ? (
            <span>This notification is on and sends each time the event happens.</span>
          ) : (
            <span className="font-medium">This notification is off, so it sends nothing.</span>
          )}
        </div>
      }
    >
      <FlowStep active highlight={hasEvent} warning={!hasEvent} clickable={!!onStepClick} onClick={() => onStepClick?.('event')}>
        <div className="text-center">
          <div className="text-xs text-muted-foreground mb-1">When</div>
          <div className="font-medium text-sm break-words">
            {hasEvent ? when : <span className="text-amber-700 dark:text-amber-400">Pick an event</span>}
          </div>
        </div>
      </FlowStep>

      <FlowArrow />

      <FlowStep active={hasEvent} highlight={hasAudience} warning={hasEvent && !hasAudience} clickable={!!onStepClick} onClick={() => onStepClick?.('audience')}>
        <div className="text-center">
          <div className="text-xs text-muted-foreground mb-1">Email</div>
          <div className="font-medium text-sm break-all">
            {hasAudience ? audience : <span className="text-amber-700 dark:text-amber-400">Pick who gets it</span>}
          </div>
        </div>
      </FlowStep>

      <FlowArrow />

      <FlowStep active={hasAudience} warning={hasAudience && !hasSubject} clickable={!!onStepClick} onClick={() => onStepClick?.('email')}>
        <div className="text-center">
          <div className="text-xs text-muted-foreground mb-1">With the subject</div>
          <div className="font-medium text-sm break-words">
            {hasSubject ? subject : <span className="text-amber-700 dark:text-amber-400">Write a subject</span>}
          </div>
          <div className="mt-1">
            <span className={enabled ? 'status-badge status-green' : 'status-badge status-gray'}>{enabled ? 'On' : 'Off'}</span>
          </div>
        </div>
      </FlowStep>
    </FlowChart>
  )
}
