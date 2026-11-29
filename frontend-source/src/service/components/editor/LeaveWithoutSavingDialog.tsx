import type { ReactNode } from 'react'
import { Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { LeavePageWarning } from './useLeavePageWarning'

/**
 * The "Leave without saving?" question an editor shows while `useLeavePageWarning` holds a move.
 * `onCloseAutoFocus` lets an editor give focus back to what was pressed to leave, such as Cancel.
 */
export function LeaveWithoutSavingDialog({ warning, onCloseAutoFocus }: { warning: LeavePageWarning; onCloseAutoFocus?: (event: Event) => void }): ReactNode {
  const { translate } = useTranslation()

  return (
    <Dialog open={warning.confirming} onOpenChange={(open) => !open && warning.stay()}>
      <DialogContent role="alertdialog" onCloseAutoFocus={onCloseAutoFocus}>
        <DialogHeader>
          <DialogTitle>{translate('Leave without saving?')}</DialogTitle>
          <DialogDescription>{translate('Your changes have not been saved. If you leave now, you will lose them.')}</DialogDescription>
        </DialogHeader>
        <DialogFooter className="flex-col gap-2 sm:flex-row sm:gap-0">
          <Button variant="outline" onClick={warning.stay}>
            {translate('Stay')}
          </Button>
          <Button variant="destructive" onClick={warning.leave}>
            {translate('Leave')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
