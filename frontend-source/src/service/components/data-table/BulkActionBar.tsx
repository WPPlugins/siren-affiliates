import * as React from 'react'
import { TourSampleBadge } from '@service/components/tour-sample'
import { X } from 'lucide-react'
import { useTranslation } from '@service/i18n'
import { usePermitted, type Permission } from '@service/components/permissions'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@service/components/ui'

export interface BulkAction {
  label: string
  /**
   * What the person's role needs to take the action, such as `update` on
   * `program`. The bar leaves out an action the role lacks, and draws
   * nothing when it lacks them all.
   */
  requires: Permission | Permission[]
  onClick: () => void | Promise<void>
  variant?: 'default' | 'destructive' | 'outline'
  confirmMessage?: string
  /**
   * Names of the records the action will touch. Shown in the confirmation
   * so the person can see which records are about to go, not only how many.
   */
  confirmItems?: string[]
}

/** How many names the confirmation lists before it says "and N more". */
const MAX_CONFIRM_ITEMS = 8

export interface BulkActionBarProps {
  selectedCount: number
  actions: BulkAction[]
  onClear: () => void
  isProcessing?: boolean
  /** The product tour's example selection: shown, marked as an example, and not usable. */
  sample?: boolean
}

export function BulkActionBar({
  selectedCount,
  actions: offered,
  onClear,
  isProcessing = false,
  sample = false,
}: BulkActionBarProps) {
  const { translate } = useTranslation()
  const [confirmAction, setConfirmAction] = React.useState<BulkAction | null>(null)
  const [isExecuting, setIsExecuting] = React.useState(false)
  const [confirmError, setConfirmError] = React.useState<string | null>(null)
  const actions = usePermitted(offered)

  if (selectedCount === 0 || actions.length === 0) {
    return null
  }

  const handleActionClick = (action: BulkAction) => {
    setConfirmError(null)
    if (action.confirmMessage) {
      setConfirmAction(action)
    } else {
      executeAction(action)
    }
  }

  const executeAction = async (action: BulkAction) => {
    setIsExecuting(true)
    setConfirmError(null)
    try {
      await action.onClick()
      setConfirmAction(null)
    } catch (err) {
      // A refused action keeps its confirmation open and says why. Without
      // this the dialog closed and the reason was only a passing toast. An
      // action with no confirmation has no dialog to show it in, and its
      // store already raised the toast.
      if (action.confirmMessage) {
        setConfirmError(err instanceof Error ? err.message : translate('The action did not go through.'))
      }
    } finally {
      setIsExecuting(false)
    }
  }

  const closeConfirm = () => {
    setConfirmAction(null)
    setConfirmError(null)
  }

  const handleConfirm = () => {
    if (confirmAction) {
      executeAction(confirmAction)
    }
  }

  const busy = isProcessing || isExecuting || sample

  return (
    <>
      <div
        className="sticky top-0 z-10 flex min-w-0 max-w-full flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 bg-primary/10 border border-primary/20 rounded-lg mb-4"
        data-tour="bulk-actions"
      >
        <div className="flex shrink-0 items-center gap-2">
          {sample && <TourSampleBadge />}
          <span className="text-sm font-medium">
            {selectedCount} {translate('selected')}
          </span>
          <Button
            variant="ghost"
            size="sm"
            onClick={onClear}
            disabled={busy}
            className="h-7 px-2"
          >
            <X className="h-4 w-4" />
            <span className="sr-only">Clear selection</span>
          </Button>
        </div>
        <div className="hidden h-4 w-px bg-border sm:block" />
        <div className="flex min-w-0 flex-wrap items-center gap-2" data-testid="bulk-actions">
          {actions.map((action, index) => (
            <Button
              key={index}
              variant={action.variant === 'destructive' ? 'destructive' : 'outline'}
              size="sm"
              onClick={() => handleActionClick(action)}
              disabled={busy}
            >
              {action.label}
            </Button>
          ))}
        </div>
        {busy && !sample && (
          <span className="ml-auto text-sm text-muted-foreground">
            {translate('Processing...')}
          </span>
        )}
      </div>

      <Dialog open={confirmAction !== null} onOpenChange={closeConfirm}>
        <DialogContent data-testid="bulk-confirm-dialog">
          <DialogHeader>
            <DialogTitle>{translate('Confirm Action')}</DialogTitle>
            <DialogDescription>
              {confirmAction?.confirmMessage}
            </DialogDescription>
          </DialogHeader>
          {confirmAction?.confirmItems && confirmAction.confirmItems.length > 0 && (
            <ul className="list-disc list-inside text-sm space-y-0.5" data-testid="bulk-confirm-items">
              {confirmAction.confirmItems.slice(0, MAX_CONFIRM_ITEMS).map((item, index) => (
                <li key={index}>{item}</li>
              ))}
              {confirmAction.confirmItems.length > MAX_CONFIRM_ITEMS && (
                <li className="list-none text-muted-foreground">
                  {translate('and')} {confirmAction.confirmItems.length - MAX_CONFIRM_ITEMS} {translate('more')}
                </li>
              )}
            </ul>
          )}
          {confirmError && (
            <div
              role="alert"
              className="p-3 bg-destructive/10 text-destructive text-sm rounded-md"
              data-testid="bulk-confirm-error"
            >
              {confirmError}
            </div>
          )}
          <DialogFooter>
            <Button
              variant="outline"
              onClick={closeConfirm}
              disabled={isExecuting}
            >
              {translate('Cancel')}
            </Button>
            <Button
              variant={confirmAction?.variant === 'destructive' ? 'destructive' : 'default'}
              onClick={handleConfirm}
              disabled={isExecuting}
            >
              {isExecuting ? translate('Processing...') : translate('Confirm')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  )
}

BulkActionBar.displayName = 'BulkActionBar'
