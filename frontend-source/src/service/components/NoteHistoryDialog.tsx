import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react'
import { Button } from '@service/components/ui/button'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@service/components/ui/dialog'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { notesApi } from '@service/api/notes'
import type { NoteLink, NoteVersion } from '@core/types/note'

const PAGE_SIZE = 50

interface NoteHistoryDialogProps {
  noteId: number
  /** The note was deleted, and `noteId` is the line it left in the activity. */
  deleted: boolean
  formatDate: (date?: string) => string
  renderBody: (body: string, links: NoteLink[]) => ReactNode
  /** The button that opened this, which gets focus back. */
  returnFocusTo: HTMLElement | null
  onClose: () => void
}

/**
 * What a handwritten note has said, newest first like the activity it opens
 * from, each version with who wrote it and when.
 */
export function NoteHistoryDialog({ noteId, deleted, formatDate, renderBody, returnFocusTo, onClose }: NoteHistoryDialogProps) {
  const [versions, setVersions] = useState<NoteVersion[]>([])
  const [total, setTotal] = useState(0)
  const [isLoading, setIsLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const closedRef = useRef(false)

  const load = useCallback(
    async (offset: number) => {
      setIsLoading(true)
      setError(null)

      try {
        const response = await notesApi.history(noteId, { number: PAGE_SIZE, offset })
        if (closedRef.current) return
        setVersions((earlier) => (offset > 0 ? [...earlier, ...response.items] : response.items))
        setTotal(response.total ?? response.items.length)
      } catch (err) {
        if (!closedRef.current) setError(err instanceof Error ? err.message : 'The history could not be loaded.')
      } finally {
        if (!closedRef.current) setIsLoading(false)
      }
    },
    [noteId],
  )

  useEffect(() => {
    closedRef.current = false
    load(0)
    return () => {
      closedRef.current = true
    }
  }, [load])

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent
        aria-describedby={undefined}
        onCloseAutoFocus={(event) => {
          event.preventDefault()
          returnFocusTo?.focus()
        }}
      >
        <DialogHeader>
          <DialogTitle>{deleted ? 'Deleted note' : 'Note history'}</DialogTitle>
        </DialogHeader>

        {error && (
          <p role="alert" className="text-sm text-destructive">
            {error}
          </p>
        )}

        {!error && !isLoading && versions.length === 0 && (
          <p className="text-sm text-muted-foreground">Nothing is kept for this note.</p>
        )}

        {versions.length > 0 && (
          <ol className="min-w-0 space-y-4" data-testid="note-versions">
            {versions.map((version) => (
              <li key={version.version} className="min-w-0 space-y-1 border-l-2 border-border pl-3 text-sm">
                <p className="text-xs text-muted-foreground [overflow-wrap:anywhere]">
                  {version.member}
                  {version.date ? ` · ${formatDate(version.date)}` : ''}
                  {version.current ? ' · Current' : ''}
                </p>
                {version.body === null ? (
                  <p className="text-muted-foreground">This version names a record you can&apos;t open.</p>
                ) : (
                  <p className="whitespace-pre-wrap [overflow-wrap:anywhere]">{renderBody(version.body, version.links)}</p>
                )}
              </li>
            ))}
          </ol>
        )}

        {isLoading && (
          <div className="flex justify-center py-2">
            <LoadingSpinner />
          </div>
        )}

        {!isLoading && !error && versions.length < total && (
          <Button variant="outline" size="sm" onClick={() => load(versions.length)}>
            Show older versions
          </Button>
        )}
      </DialogContent>
    </Dialog>
  )
}
