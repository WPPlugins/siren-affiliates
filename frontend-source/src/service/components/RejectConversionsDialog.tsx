import { useTranslation } from '@service/i18n'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@service/components/ui'
import { ActivityNoteForm } from '@service/components/ActivityNoteForm'
import { REJECT_REASON_MAX_LENGTH } from '@core/types/note'

export interface RejectConversionsDialogProps {
  open: boolean
  onClose: () => void
  /** How many conversions the member is rejecting. */
  count: number
  /** Rejects them with the reason, which may be empty. Throw to show the error and keep the dialog open. */
  onReject: (reason: string) => Promise<void>
}

/**
 * Asks for an optional reason before conversions are rejected. The reason is
 * saved as a note by the member on each conversion and shows with the
 * rejection in its activity. Only the team sees it.
 */
export function RejectConversionsDialog({ open, onClose, count, onReject }: RejectConversionsDialogProps) {
  const { translate } = useTranslation()

  return (
    <Dialog open={open} onOpenChange={(next) => { if (!next) onClose() }}>
      <DialogContent data-testid="reject-conversions-dialog">
        <DialogHeader>
          <DialogTitle>
            {count === 1 ? translate('Reject this conversion?') : `${translate('Reject')} ${count} ${translate('conversions?')}`}
          </DialogTitle>
          <DialogDescription>
            {translate('Its reward is cancelled unless it was already paid. You can add a reason. It shows with the rejection in the activity, and only your team sees it.')}
          </DialogDescription>
        </DialogHeader>
        {open && (
          <ActivityNoteForm
            label={translate('Reason (optional)')}
            placeholder={translate('Why are you rejecting it? Type { to link a record.')}
            submitLabel={translate('Reject')}
            maxLength={REJECT_REASON_MAX_LENGTH}
            optional
            onSubmit={async (reason) => {
              await onReject(reason)
              onClose()
            }}
            onCancel={onClose}
          />
        )}
      </DialogContent>
    </Dialog>
  )
}
