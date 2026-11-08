import * as React from 'react'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'

interface ConfirmDialogProps {
  /** Whether the dialog shows. */
  open: boolean
  /** Called with false when the person cancels or closes the dialog. */
  onOpenChange: (open: boolean) => void
  /** Names the action, such as "Remove member". */
  title: React.ReactNode
  /** Says what happens and whether it can be undone. */
  description: React.ReactNode
  /** The button that backs out. Defaults to "Cancel". */
  cancelLabel?: string
  /** The action button's text, such as "Remove". */
  confirmLabel: string
  /** The action button's text while the action runs, such as "Removing...". */
  busyLabel: string
  /** Runs the action. The dialog stays open and busy until it settles. */
  onConfirm: () => void | Promise<void>
  /** A destructive red button. True by default, since most confirmations guard a removal. */
  destructive?: boolean
  /** Places focus when the dialog closes, as when it opened from no button. */
  onCloseAutoFocus?: (event: Event) => void
  /** Anything the person sets before confirming, such as a checkbox. */
  children?: React.ReactNode
}

/**
 * The confirmation the core screens show before a destructive action: a title
 * that names it, a line that says what happens, then an outline Cancel and the
 * action. Use it in place of `window.confirm`.
 *
 * It closes itself once `onConfirm` settles. When `onConfirm` throws, the
 * dialog stays open so the person can try again, and the caller reports the
 * error.
 */
export function ConfirmDialog({
  open,
  onOpenChange,
  title,
  description,
  cancelLabel,
  confirmLabel,
  busyLabel,
  onConfirm,
  destructive = true,
  onCloseAutoFocus,
  children,
}: ConfirmDialogProps) {
  const { translate } = useTranslation()
  const [busy, setBusy] = React.useState(false)

  const handleConfirm = async () => {
    setBusy(true)
    try {
      await onConfirm()
      onOpenChange(false)
    } catch {
      // The caller has told the person what went wrong. Stay open for a retry.
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
      <DialogContent onCloseAutoFocus={onCloseAutoFocus}>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>
        {children}
        {/* On a narrow screen the buttons stack in the order written, so the
            safe choice comes first and the action sits below it. */}
        <DialogFooter className="flex-col gap-2 sm:flex-row sm:gap-0">
          <Button variant="outline" onClick={() => onOpenChange(false)} disabled={busy}>
            {cancelLabel ?? translate('Cancel')}
          </Button>
          <Button variant={destructive ? 'destructive' : 'default'} onClick={handleConfirm} disabled={busy}>
            {busy ? busyLabel : confirmLabel}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
