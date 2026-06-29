import * as React from 'react'
import { X } from 'lucide-react'
import { useTranslation } from '@service/i18n'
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
  onClick: () => void | Promise<void>
  variant?: 'default' | 'destructive' | 'outline'
  confirmMessage?: string
}

export interface BulkActionBarProps {
  selectedCount: number
  actions: BulkAction[]
  onClear: () => void
  isProcessing?: boolean
}

export function BulkActionBar({
  selectedCount,
  actions,
  onClear,
  isProcessing = false,
}: BulkActionBarProps) {
  const { translate } = useTranslation()
  const [confirmAction, setConfirmAction] = React.useState<BulkAction | null>(null)
  const [isExecuting, setIsExecuting] = React.useState(false)

  if (selectedCount === 0) {
    return null
  }

  const handleActionClick = (action: BulkAction) => {
    if (action.confirmMessage) {
      setConfirmAction(action)
    } else {
      executeAction(action)
    }
  }

  const executeAction = async (action: BulkAction) => {
    setIsExecuting(true)
    try {
      await action.onClick()
    } finally {
      setIsExecuting(false)
      setConfirmAction(null)
    }
  }

  const handleConfirm = () => {
    if (confirmAction) {
      executeAction(confirmAction)
    }
  }

  const busy = isProcessing || isExecuting

  return (
    <>
      <div className="sticky top-0 z-10 flex items-center gap-4 px-4 py-3 bg-primary/10 border border-primary/20 rounded-lg mb-4">
        <div className="flex items-center gap-2">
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
        <div className="h-4 w-px bg-border" />
        <div className="flex items-center gap-2">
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
        {busy && (
          <span className="ml-auto text-sm text-muted-foreground">
            {translate('Processing...')}
          </span>
        )}
      </div>

      <Dialog open={confirmAction !== null} onOpenChange={() => setConfirmAction(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Confirm Action')}</DialogTitle>
            <DialogDescription>
              {confirmAction?.confirmMessage}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button
              variant="outline"
              onClick={() => setConfirmAction(null)}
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
