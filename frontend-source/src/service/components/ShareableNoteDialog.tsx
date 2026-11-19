import { useEffect, useState } from 'react'
import { NoteFormDialog, NOTE_SHARE_COPY, type NoteShareChoice } from '@service/components/NoteFormDialog'
import { usePlatform, type NoteSharingExtension } from '@service/contexts/platform'

type NoteFormDialogProps = Parameters<typeof NoteFormDialog>[0]

/** Which note the choice is about: one about to be written on a record, or one already saved. */
export type ShareScope =
  | { kind: 'new'; sourceType: string; sourceId: number }
  | { kind: 'saved'; noteId: number }

interface ShareState {
  /** Null until Siren answers. */
  name: string | null
  /** True when the record is one collaborator's own. */
  shareable: boolean
  /** True when Siren couldn't read whether a saved note is shared. */
  unreadable: boolean
  /** What the note was when the dialog opened. */
  initiallyShared: boolean
  checked: boolean
}

const PENDING: ShareState = { name: null, shareable: false, unreadable: false, initiallyShared: false, checked: false }

/** Reads who the note could be shared with, and for a saved note whether it is. Quiet when the platform has no sharing. */
function useShareState(sharing: NoteSharingExtension | undefined, scope: ShareScope) {
  const [state, setState] = useState<ShareState>(PENDING)
  const key = scope.kind === 'new' ? `new:${scope.sourceType}:${scope.sourceId}` : `saved:${scope.noteId}`

  useEffect(() => {
    if (!sharing) return
    let live = true

    const read = scope.kind === 'new'
      ? sharing.target(scope.sourceType, scope.sourceId).then((answer) => ({ ...answer, shared: false }))
      : sharing.current(scope.noteId)

    read.then(
      (answer) => {
        if (live) setState({ name: answer.collaboratorName, shareable: answer.shareable, unreadable: false, initiallyShared: answer.shared, checked: answer.shared })
      },
      () => {
        // A new note that can't be checked offers nothing. A saved note shows
        // the choice locked, so it is never drawn unticked as if private.
        if (live && scope.kind === 'saved') setState({ ...PENDING, shareable: true, unreadable: true })
      },
    )

    return () => {
      live = false
    }
    // The key names the scope, which is rebuilt on every render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [sharing, key])

  return [state, setState] as const
}

interface ShareableNoteDialogProps extends Omit<NoteFormDialogProps, 'onSubmit' | 'shareChoice'> {
  scope: ShareScope
  /** False where the text isn't a note a collaborator could be shown, such as a rejection reason. */
  offerShare?: boolean
  /** Saves the text and answers the note's id, or null when the server named none. */
  saveText: (text: string) => Promise<number | null>
  /** Runs once the text is saved: close the dialog and read the feed again. */
  onSaved: () => void
  /** Runs when the text saved but the share didn't. */
  onShareFailed: () => void
}

/**
 * A note dialog with the "Share with <collaborator>" choice, where the
 * platform supplies note sharing (Siren Cloud). Everywhere else it is the
 * plain dialog and asks nothing about sharing.
 *
 * Order keeps a failure private: stopping a share happens before the text is
 * saved, and starting one after, so neither failure leaves words visible that
 * the manager meant to hide or hid before they were written.
 */
export function ShareableNoteDialog({ scope, offerShare = true, saveText, onSaved, onShareFailed, ...dialog }: ShareableNoteDialogProps) {
  const sharing = usePlatform().extensions?.noteSharing
  const [state, setState] = useShareState(offerShare ? sharing : undefined, scope)

  const offered = offerShare && Boolean(sharing) && state.shareable
  let shareChoice: NoteShareChoice | undefined
  if (offered) {
    shareChoice = {
      label: NOTE_SHARE_COPY.label(state.name),
      checked: state.checked,
      disabled: state.unreadable,
      description: state.unreadable ? NOTE_SHARE_COPY.unavailable : state.name ? NOTE_SHARE_COPY.notice(state.name) : undefined,
      onCheckedChange: (checked) => setState((previous) => ({ ...previous, checked })),
    }
  }

  const submit = async (text: string) => {
    const change = offered && !state.unreadable && sharing && state.checked !== state.initiallyShared ? sharing : null

    // Stopping a share comes first. If it fails the text stays unsaved and the error shows.
    if (change && !state.checked && scope.kind === 'saved') await change.save(scope.noteId, false)

    const noteId = await saveText(text)

    if (change && state.checked) {
      try {
        if (noteId === null) throw new Error('The note has no id to share.')
        await change.save(noteId, true)
      } catch {
        onShareFailed()
      }
    }
    onSaved()
  }

  return <NoteFormDialog {...dialog} shareChoice={shareChoice} onSubmit={submit} />
}

