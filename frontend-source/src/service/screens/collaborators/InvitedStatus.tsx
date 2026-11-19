import { Button } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { Permitted } from '@service/components/permissions'
import type { Collaborator } from '@core/types/collaborator'

/**
 * What the collaborator list shows under an invited person's status: where
 * their invitation stands, in plain words, and the two things a merchant can
 * do about it. Sending it again counts toward the day's invitations.
 * Cancelling takes them off the list and stops the link in their email
 * working.
 */
export function InvitedStatus({
  collaborator,
  onResend,
  onCancel,
  disabled = false,
}: {
  collaborator: Collaborator
  onResend: (collaborator: Collaborator) => void
  onCancel: (collaborator: Collaborator) => void
  disabled?: boolean
}) {
  const { translate } = useTranslation()
  const note = invitationNote(collaborator, translate)

  return (
    <div className="mt-1 flex flex-col gap-1" data-testid={`invitation-${collaborator.id}`}>
      {note && <span className="text-xs text-muted-foreground">{note}</span>}
      <Permitted requires={{ action: 'update', target: 'collaborator' }}>
      <div className="flex gap-2">
        <Button
          type="button"
          variant="outline"
          size="sm"
          className="h-7 px-2 text-xs"
          disabled={disabled}
          onClick={() => onResend(collaborator)}
        >
          {translate('Resend')}
        </Button>
        <Button
          type="button"
          variant="ghost"
          size="sm"
          className="h-7 px-2 text-xs text-destructive hover:text-destructive"
          disabled={disabled}
          onClick={() => onCancel(collaborator)}
        >
          {translate('Cancel invitation')}
        </Button>
      </div>
      </Permitted>
    </div>
  )
}

/**
 * Where the invitation stands, in the merchant's terms. Nothing when the
 * list did not say.
 */
function invitationNote(
  collaborator: Collaborator,
  translate: (text: string) => string
): string | null {
  const invitation = collaborator.invitation

  if (!invitation) {
    return null
  }

  switch (invitation.state) {
    case 'held':
      return translate('Waiting for your email confirmation')
    case 'sending':
      return translate('Sending')
    case 'expired':
      return translate('Invitation expired')
    case 'failed':
      return translate('Invitation not delivered')
    case 'sent':
      return invitation.sentAt
        ? `${translate('Sent')} ${formatSentDate(invitation.sentAt)}`
        : translate('Sent')
    default:
      return null
  }
}

function formatSentDate(value: string): string {
  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return ''
  }

  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
}
