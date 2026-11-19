import { useId, useState, type ReactNode } from 'react'
import { cn } from '@service/components/lib/utils'
import { Button } from '@service/components/ui/button'
import { NoteBodyEditor } from '@service/components/NoteBodyEditor'
import { HANDWRITTEN_NOTE_MAX_LENGTH, type NoteLink } from '@core/types/note'
import { codePointLength } from '@core/utils/handwrittenNote'

interface ActivityNoteFormProps {
  /** The text to start with, when changing a note. */
  initialBody?: string
  /** The names of the records the starting text links. */
  links?: NoteLink[]
  submitLabel: string
  /** The visible label over the box. */
  label?: string
  /** Leaves the visible label out, where a dialog's title already names the box. */
  hideLabel?: boolean
  /** Moves focus into the box when it appears, as when a note opens for editing. */
  autoFocus?: boolean
  placeholder?: string
  /** The most characters the note holds. Defaults to a handwritten note's limit. */
  maxLength?: number
  /** Lets the form be sent with nothing written, as when a note is optional. */
  optional?: boolean
  /** Draws what is written, as the feed will. Shows only once something is written. */
  renderPreview?: (body: string, links: NoteLink[]) => ReactNode
  /** Places the counter, buttons and error, as a dialog keeps them in view. */
  footerClassName?: string
  /** Something drawn between the preview and the buttons, such as a dialog's share choice. */
  extra?: ReactNode
  /** Hears the text as it is typed. */
  onBodyChange?: (body: string) => void
  /** Saves the note. Throw to show the error under the box. */
  onSubmit: (body: string) => Promise<void>
  onCancel?: () => void
}

/**
 * A small form for a note written by hand. Typing `{` in it links another
 * record, as a merge tag goes in an email ({@link NoteBodyEditor}). Notes stay
 * in Siren and send nothing to anyone.
 */
export function ActivityNoteForm({
  initialBody = '',
  links,
  submitLabel,
  label = 'Note',
  hideLabel = false,
  autoFocus = false,
  placeholder,
  maxLength = HANDWRITTEN_NOTE_MAX_LENGTH,
  optional = false,
  renderPreview,
  footerClassName,
  extra,
  onBodyChange,
  onSubmit,
  onCancel,
}: ActivityNoteFormProps) {
  const id = useId()
  const [body, setBody] = useState(initialBody)
  const [bodyLinks, setBodyLinks] = useState<NoteLink[]>(links ?? [])
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const [resetKey, setResetKey] = useState(0)

  // The server counts characters as code points, so an emoji counts as one.
  const length = codePointLength(body)
  const tooLong = length > maxLength

  const canSave = (optional || body.trim() !== '') && !tooLong && !saving

  const submit = async (event: React.FormEvent) => {
    event.preventDefault()
    if (!canSave) return

    setSaving(true)
    setError(null)
    try {
      await onSubmit(body.trim())
      setBody('')
      setResetKey((key) => key + 1)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'The note could not be saved.')
    } finally {
      setSaving(false)
    }
  }

  return (
    <form onSubmit={submit} className="space-y-2" aria-label="Write a note">
      {!hideLabel && <span className="block text-xs text-muted-foreground">{label}</span>}
      <NoteBodyEditor
        id={`${id}-body`}
        initialBody={initialBody}
        links={links}
        label={label}
        placeholder={placeholder ?? 'Write a note. Type { to link a record. Only your team sees it.'}
        describedBy={`${id}-count${error ? ` ${id}-error` : ''}`}
        invalid={tooLong}
        autoFocus={autoFocus}
        resetKey={resetKey}
        onChange={(text) => {
          setBody(text)
          onBodyChange?.(text)
        }}
        onLinksChange={setBodyLinks}
      />
      {renderPreview && body.trim() !== '' && (
        <div role="group" aria-label="Preview" className="space-y-1 pt-1">
          <span aria-hidden="true" className="block text-xs text-muted-foreground">
            Preview
          </span>
          <p className="max-h-48 overflow-y-auto whitespace-pre-wrap break-words rounded-md border border-border bg-muted/30 p-3 text-sm">
            {renderPreview(body.trim(), bodyLinks)}
          </p>
        </div>
      )}
      {extra}
      <div className={cn('space-y-2', footerClassName)}>
        <div className="flex items-center justify-between gap-2">
          <span id={`${id}-count`} className={tooLong ? 'text-xs text-destructive' : 'text-xs text-muted-foreground'}>
            {length} of {maxLength}
          </span>
          <div className="flex gap-2">
            {onCancel && (
              <Button type="button" variant="ghost" size="sm" onClick={onCancel} disabled={saving}>
                Cancel
              </Button>
            )}
            <Button type="submit" size="sm" disabled={!canSave}>
              {saving ? 'Saving…' : submitLabel}
            </Button>
          </div>
        </div>
        {error && (
          <p id={`${id}-error`} role="alert" className="text-sm text-destructive">
            {error}
          </p>
        )}
      </div>
    </form>
  )
}
