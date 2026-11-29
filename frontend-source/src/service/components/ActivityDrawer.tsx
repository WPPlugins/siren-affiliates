import { useEffect, useState } from 'react'
import { Activity } from 'lucide-react'
import { Button } from '@service/components/ui/button'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetTitle,
  SheetTrigger,
} from '@service/components/ui/sheet'
import { ActivityTimeline, type ActivityReader } from '@service/components/ActivityTimeline'
import type { NoteSourceType } from '@core/types/note'

interface ActivityDrawerProps {
  /** Entity type the drawer tracks (e.g. 'collaborator', 'program', 'property'). */
  sourceType: NoteSourceType
  /**
   * Specific record ID. Omit for list-screen "all X" drawers; pass a number
   * for per-record drawers on detail screens.
   */
  sourceId?: number | null
  /** Button label. Defaults to "Activity". */
  buttonLabel?: string
  /** Optional override for the ActivityTimeline's title descriptor. */
  contextLabel?: string
  /** The timeline's heading in place of "Activity for {contextLabel}". */
  title?: string
  /** Hide the note box, for a record Siren erased. */
  notesLocked?: boolean
  /** Page size for the drawer feed. Defaults to 30 — the drawer has the full
   *  viewport height so it can show more than a per-record card. */
  pageSize?: number
  /**
   * Opens the drawer from outside, for a list row's own "Activity" action.
   * A controlled drawer shows no button of its own.
   */
  open?: boolean
  /** Called when a controlled drawer closes. */
  onOpenChange?: (open: boolean) => void
  /**
   * Read the feed from here instead of the manager's notes route. The drawer
   * is then read-only, with no search or date filters. Memoize it.
   */
  reader?: ActivityReader
  /**
   * Read lines from here as well as the notes route, merged into the notes
   * by date. The drawer keeps its note box, search and date filters. Memoize it.
   */
  alsoReads?: ActivityReader
}

/**
 * A right-side slide-out drawer that hosts the zoomed-out activity feed for
 * a list screen. The timeline mounts in `embedded` mode so it renders as
 * native drawer content (no card chrome) and fills the drawer's full height.
 *
 * The timeline only mounts when the drawer is opened so list screens don't
 * pay for the initial fetch until the user asks for it.
 */
export function ActivityDrawer({
  sourceType,
  sourceId,
  buttonLabel,
  contextLabel,
  title,
  notesLocked,
  pageSize = 30,
  open: controlledOpen,
  onOpenChange,
  reader,
  alsoReads,
}: ActivityDrawerProps) {
  const [ownOpen, setOwnOpen] = useState(false)
  const controlled = controlledOpen !== undefined
  const open = controlled ? controlledOpen : ownOpen
  const setOpen = (next: boolean) => {
    if (!controlled) setOwnOpen(next)
    onOpenChange?.(next)
  }

  // Deep link support — when a shared URL lands on a list screen with a
  // `#note-X` hash, auto-open the drawer so the timeline inside can scroll
  // to the target. Without this the drawer would stay closed and the hash
  // would be ignored.
  useEffect(() => {
    // A reader's lines are not the manager's notes, so a #note-X address names nothing in them.
    if (reader) return
    const openIfHashPresent = () => {
      if (/^#note-\d+$/.test(window.location.hash)) {
        setOwnOpen(true)
      }
    }
    openIfHashPresent()
    window.addEventListener('hashchange', openIfHashPresent)
    return () => window.removeEventListener('hashchange', openIfHashPresent)
  }, [reader])

  return (
    <Sheet open={open} onOpenChange={setOpen}>
      {controlled ? null : (
        <SheetTrigger asChild>
          <Button variant="outline" size="sm">
            <Activity className="h-4 w-4 mr-2" />
            {buttonLabel ?? 'Activity'}
          </Button>
        </SheetTrigger>
      )}
      <SheetContent
        side="right"
        className="w-full sm:max-w-lg p-0 flex flex-col"
      >
        {/* The timeline shows its own heading. These name the drawer for
            screen readers, which a dialog needs. */}
        <SheetTitle className="sr-only">{buttonLabel ?? 'Activity'}</SheetTitle>
        <SheetDescription className="sr-only">
          {contextLabel ? `What happened to ${contextLabel}, newest first.` : 'What happened, newest first.'}
        </SheetDescription>
        <div className="flex-1 min-h-0 p-6">
          {open && (
            <ActivityTimeline
              sourceType={sourceType}
              sourceId={sourceId}
              contextLabel={contextLabel}
              title={title}
              pageSize={pageSize}
              notesLocked={notesLocked}
              reader={reader}
              alsoReads={alsoReads}
              embedded
            />
          )}
        </div>
      </SheetContent>
    </Sheet>
  )
}
