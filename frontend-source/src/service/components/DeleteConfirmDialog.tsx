import * as React from 'react'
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

/**
 * What a record still has attached, as the deletion-blockers endpoint
 * reports it.
 */
export interface DeletionBlockers {
  canDeletePermanently: boolean
  blockers: Array<{ key: string; count: number; label: string }>
  summary: string
}

export interface DeleteConfirmDialogProps {
  open: boolean
  onClose: () => void
  /** What to call the record in a sentence, for example "collaborator". */
  noun: string
  /** The record's own name, so the person can see what they are about to delete. */
  name: string
  /** True for a delete that cannot be undone. False for a move to Trash. */
  permanent: boolean
  /** Dialog heading. */
  title: string
  /** Runs the delete. A rejection is shown in the dialog and keeps it open. */
  onConfirm: () => Promise<void>
  /**
   * Asks the server what the record still has attached. When given, the
   * dialog shows the answer, and a permanent delete that would be refused
   * cannot be confirmed.
   */
  loadBlockers?: () => Promise<DeletionBlockers>
  /** Label of the confirm button. */
  confirmLabel?: string
  /** What else the delete does or leaves alone, in a sentence or two, said under the warning. */
  consequence?: string
  /**
   * Where focus goes when the dialog closes, for a dialog opened from state
   * with no trigger for Radix to give focus back to.
   */
  onCloseAutoFocus?: (event: Event) => void
}

/**
 * Confirms a delete by name.
 *
 * Every delete dialog used to say "this collaborator" or "this program", so
 * nothing on screen confirmed which record was about to go. This one names
 * the record. It also says what the record still has attached, and when the
 * server refuses the delete it shows the server's reason in place and stays
 * open.
 */
export function DeleteConfirmDialog({
  open,
  onClose,
  noun,
  name,
  permanent,
  title,
  onConfirm,
  loadBlockers,
  confirmLabel,
  consequence,
  onCloseAutoFocus,
}: DeleteConfirmDialogProps) {
  const { translate } = useTranslation()
  const [blockers, setBlockers] = React.useState<DeletionBlockers | null>(null)
  const [isChecking, setIsChecking] = React.useState(false)
  const [isDeleting, setIsDeleting] = React.useState(false)
  const [error, setError] = React.useState<string | null>(null)

  // Keep the latest loader without making it a reason to ask again.
  const loadBlockersRef = React.useRef(loadBlockers)
  loadBlockersRef.current = loadBlockers

  React.useEffect(() => {
    setError(null)
    setBlockers(null)

    const load = loadBlockersRef.current
    if (!open || !load) {
      setIsChecking(false)
      return
    }

    let cancelled = false
    setIsChecking(true)
    load()
      .then((result) => {
        if (!cancelled) setBlockers(result)
      })
      .catch(() => {
        // The check is a courtesy. The delete itself still refuses on the
        // server, so a failed lookup must not block the dialog.
        if (!cancelled) setBlockers(null)
      })
      .finally(() => {
        if (!cancelled) setIsChecking(false)
      })

    return () => {
      cancelled = true
    }
  }, [open, name])

  const hasAttached = !!blockers && blockers.blockers.length > 0
  const isRefused = permanent && hasAttached

  const handleConfirm = async () => {
    setError(null)
    setIsDeleting(true)
    try {
      await onConfirm()
      onClose()
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('The delete did not go through.'))
    } finally {
      setIsDeleting(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => { if (!next) onClose() }}>
      <DialogContent data-testid="delete-confirm-dialog" onCloseAutoFocus={onCloseAutoFocus}>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>
            <strong data-testid="delete-confirm-name">{name}</strong>{' '}
            {permanent
              ? translate('will be permanently deleted. This cannot be undone.')
              : translate('will be moved to Trash. You can restore it from the Trash view.')}
          </DialogDescription>
          {consequence && <p className="text-sm text-muted-foreground">{consequence}</p>}
        </DialogHeader>

        {isChecking && (
          <p className="text-sm text-muted-foreground">{translate('Checking what is still attached...')}</p>
        )}

        {hasAttached && !isRefused && (
          <div
            className="p-3 bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-200 text-sm rounded-md space-y-1"
            data-testid="delete-confirm-attached"
          >
            <p className="font-medium">
              {translate('Still attached:')} {blockers.summary}.
            </p>
            <p>
              {translate('These stay on record. Nothing new is credited or paid while this')} {noun}{' '}
              {translate('is in the Trash, and they must be settled before it can be deleted permanently.')}
            </p>
          </div>
        )}

        {isRefused && (
          <div
            role="alert"
            className="p-3 bg-destructive/10 text-destructive text-sm rounded-md"
            data-testid="delete-confirm-refused"
          >
            {translate('This')} {noun} {translate('cannot be permanently deleted yet. It still has')}{' '}
            {blockers.summary}. {translate('Settle or cancel them first.')}
          </div>
        )}

        {error && (
          <div
            role="alert"
            className="p-3 bg-destructive/10 text-destructive text-sm rounded-md"
            data-testid="delete-confirm-error"
          >
            {error}
          </div>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={onClose} disabled={isDeleting}>
            {translate('Cancel')}
          </Button>
          <Button
            variant={permanent ? 'destructive' : 'default'}
            onClick={handleConfirm}
            disabled={isDeleting || isChecking || isRefused}
            data-testid="delete-confirm-button"
          >
            {isDeleting
              ? translate('Deleting...')
              : confirmLabel ?? (permanent ? translate('Delete Permanently') : translate('Move to Trash'))}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

DeleteConfirmDialog.displayName = 'DeleteConfirmDialog'
