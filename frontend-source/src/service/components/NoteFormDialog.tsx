import { useEffect, useRef, useState, type CSSProperties, type ReactNode } from 'react'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@service/components/ui'
import { ActivityNoteForm } from '@service/components/ActivityNoteForm'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { useTranslation } from '@service/i18n'
import type { NoteLink } from '@core/types/note'

interface NoteFormDialogProps {
  /** Names the dialog. */
  title: string
  /** The accessible name of the box. */
  label: string
  submitLabel: string
  /** The text to start with, when changing a note. */
  initialBody?: string
  /** The names of the records the starting text links. */
  links?: NoteLink[]
  /** The most characters the note holds. Defaults to a handwritten note's limit. */
  maxLength?: number
  /** Draws the text as the activity feed will draw it. */
  renderPreview: (body: string, links: NoteLink[]) => ReactNode
  /** Saves the note and closes the dialog. Throw to show the error and keep the text. */
  onSubmit: (body: string) => Promise<void>
  /** Closes the dialog with nothing saved. */
  onClose: () => void
  /** Gets focus once the dialog is gone. Leave out when the caller places it. */
  returnFocusTo?: HTMLElement | null
}

/**
 * The part of the screen a phone's keyboard leaves showing, as CSS variables.
 * `100dvh` does not shrink for the keyboard, so a dialog sized by it would hide
 * its Save button underneath. A browser without the API uses the fallbacks in
 * the dialog's classes.
 */
function useVisibleViewport(): CSSProperties {
  const [visible, setVisible] = useState<{ top: number; height: number } | null>(null)

  useEffect(() => {
    const viewport = window.visualViewport
    if (!viewport) return

    const read = () => setVisible({ top: viewport.offsetTop, height: viewport.height })
    read()
    viewport.addEventListener('resize', read)
    viewport.addEventListener('scroll', read)

    return () => {
      viewport.removeEventListener('resize', read)
      viewport.removeEventListener('scroll', read)
    }
  }, [])

  return visible
    ? ({ '--note-dialog-top': `${visible.top}px`, '--note-dialog-height': `${visible.height}px` } as CSSProperties)
    : {}
}

/**
 * The modal a note is written or changed in, with a live preview under the box.
 * It sits near the top of the screen so the box stays put when the preview
 * appears, and so the picker and the keyboard have room below the cursor. Draw
 * it only while it is open, so each opening starts from its own text.
 */
export function NoteFormDialog({
  title,
  label,
  submitLabel,
  initialBody = '',
  links,
  maxLength,
  renderPreview,
  onSubmit,
  onClose,
  returnFocusTo,
}: NoteFormDialogProps) {
  const { translate } = useTranslation()
  const viewport = useVisibleViewport()
  const content = useRef<HTMLDivElement | null>(null)
  const [body, setBody] = useState(initialBody)
  const [saving, setSaving] = useState(false)
  const [asking, setAsking] = useState(false)

  const requestClose = () => {
    if (saving) return

    if (body.trim() === initialBody.trim()) onClose()
    else setAsking(true)
  }

  const submit = async (text: string) => {
    setSaving(true)
    try {
      await onSubmit(text)
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(next) => { if (!next) requestClose() }}>
      <DialogContent
        ref={content}
        aria-describedby={undefined}
        style={viewport}
        className="top-[calc(var(--note-dialog-top,0px)+0.5rem)] max-h-[calc(var(--note-dialog-height,100dvh)-1rem)] max-w-2xl translate-y-0 pb-0 data-[state=open]:[--tw-enter-translate-y:0] sm:top-[calc(var(--note-dialog-top,0px)+10vh)] sm:max-h-[calc(var(--note-dialog-height,100dvh)-10vh-1rem)] sm:pb-0 [&_.siren-notification-body]:max-h-[calc(var(--note-dialog-height,100dvh)*0.4)] [&_.siren-notification-body]:min-h-[96px] [&_.siren-notification-body]:overflow-y-auto [&_.siren-notification-body]:text-base sm:[&_.siren-notification-body]:min-h-[200px] sm:[&_.siren-notification-body]:text-sm"
        // The box starts with the cursor, not the toolbar above it.
        onOpenAutoFocus={(event) => {
          event.preventDefault()
          content.current?.querySelector<HTMLElement>('[role="textbox"]')?.focus()
        }}
        onCloseAutoFocus={(event) => {
          event.preventDefault()
          returnFocusTo?.focus()
        }}
      >
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
        </DialogHeader>
        <ActivityNoteForm
          initialBody={initialBody}
          links={links}
          submitLabel={submitLabel}
          label={label}
          hideLabel
          autoFocus
          maxLength={maxLength}
          renderPreview={renderPreview}
          footerClassName="sticky bottom-0 bg-background pb-4 pt-2 sm:pb-6"
          onBodyChange={setBody}
          onSubmit={submit}
          onCancel={requestClose}
        />
        <ConfirmDialog
          open={asking}
          onOpenChange={setAsking}
          title={translate('Discard this note?')}
          description={translate('What you wrote here will not be saved.')}
          cancelLabel={translate('Keep writing')}
          confirmLabel={translate('Discard')}
          busyLabel={translate('Discarding…')}
          onConfirm={onClose}
          // Back to writing, the cursor goes where it was. After Discard the note's
          // dialog is gone and puts focus back itself.
          onCloseAutoFocus={(event) => {
            event.preventDefault()
            content.current?.querySelector<HTMLElement>('[role="textbox"]')?.focus()
          }}
        />
      </DialogContent>
    </Dialog>
  )
}
