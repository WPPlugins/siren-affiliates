import { useMemo, type ReactNode } from 'react'
import { EventChart } from '@service/components/event-chart'
import { Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { fill } from '@service/i18n/text'
import type { ProgramEditorValues } from './programEditorValues'
import { previewProgramFromValues } from './programPreview'

export interface ProgramPreviewDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  /** What is on screen now, saved or not. */
  values: ProgramEditorValues
  /** The saved program being edited, or null in the create wizard. */
  programId: number | null
  /**
   * The program is being set up in the wizard. Its draft has an id, so the
   * chart draws it under `program:<id>`, but the description still says
   * nothing is saved until it is created.
   */
  settingUp?: boolean
}

/**
 * "See how this works with your other programs". Opens in place over the edit
 * screen or the wizard's Review step, in the app's dialog, and never navigates
 * or touches the form, so closing it returns to the same state.
 *
 * - Title "How {name} would work with your other programs".
 * - Description, editing: "A preview with your unsaved changes. Nothing changes
 *   until you select Update." Creating: "A preview of the program you're
 *   setting up. Nothing is saved until you create it."
 * - The body is EventChart with a `preview` subject built by
 *   previewProgramFromValues (programPreview.ts), rebuilt whenever `values`
 *   change while the dialog is open. The previewed card shows a "Preview"
 *   pill and no link to a record. Each step the unsaved program adds is
 *   labelled by its engagement type's registered name, so a coupon code
 *   step reads "Coupon Code Used".
 * - The footer button "Back to editing" closes it.
 */
export function ProgramPreviewDialog({ open, onOpenChange, values, programId, settingUp = false }: ProgramPreviewDialogProps): ReactNode {
  const { translate } = useTranslation()
  const program = useMemo(() => previewProgramFromValues(values, programId), [values, programId])
  const title = fill(translate('How {name} would work with your other programs'), { name: values.name })
  const description =
    programId === null || settingUp
      ? translate("A preview of the program you're setting up. Nothing is saved until you create it.")
      : translate('A preview with your unsaved changes. Nothing changes until you select Update.')

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-4xl">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>
        {open ? <EventChart subject={{ kind: 'preview', program }} /> : null}
        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            {translate('Back to editing')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
