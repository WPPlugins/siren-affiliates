import type { ReactNode } from 'react'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { useTranslation } from '@service/i18n'

export interface TaxesConfirmDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  /**
   * Which record the taxes count toward. It picks the wording: a program pays
   * commissions on taxes, a distributor adds them to the pool it shares.
   */
  recordKind: 'program' | 'distributor'
  /** Called when the person confirms. The caller turns taxes on. Cancel turns nothing on. */
  onConfirm: () => void
}

/**
 * The confirmation shown before taxes count toward a reward, for programs and
 * distributors. It is a thin wrapper that passes this wording to the shared
 * ConfirmDialog (`@service/components/confirm-dialog`) and adds no behavior
 * of its own.
 */
export function TaxesConfirmDialog({ open, onOpenChange, recordKind, onConfirm }: TaxesConfirmDialogProps): ReactNode {
  const { translate } = useTranslation()

  const description =
    recordKind === 'program'
      ? translate(
          "Including taxes means you will pay commissions on amounts the store passes on to the government. Most stores leave taxes out, since the store doesn't keep them.",
        )
      : translate(
          "The tax part of each sale will be added to the pool the distributor shares. Most stores leave taxes out, since the store passes them on and doesn't keep them.",
        )

  return (
    <ConfirmDialog
      open={open}
      onOpenChange={onOpenChange}
      title={translate('Include taxes?')}
      description={description}
      confirmLabel={translate('Include taxes')}
      cancelLabel={translate('Cancel')}
      busyLabel={translate('Including taxes...')}
      destructive={false}
      onConfirm={onConfirm}
    />
  )
}
