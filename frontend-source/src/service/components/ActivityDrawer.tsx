import { useEffect, useState } from 'react'
import { Activity } from 'lucide-react'
import { Button } from '@service/components/ui/button'
import {
  Sheet,
  SheetContent,
  SheetTrigger,
} from '@service/components/ui/sheet'
import { ActivityTimeline } from '@service/components/ActivityTimeline'

interface ActivityDrawerProps {
  /** Entity type the drawer tracks (e.g. 'collaborator', 'program'). */
  sourceType: string
  /**
   * Specific record ID. Omit for list-screen "all X" drawers; pass a number
   * for per-record drawers on detail screens.
   */
  sourceId?: number | null
  /** Button label. Defaults to "Activity". */
  buttonLabel?: string
  /** Optional override for the ActivityTimeline's title descriptor. */
  contextLabel?: string
  /** Page size for the drawer feed. Defaults to 30 — the drawer has the full
   *  viewport height so it can show more than a per-record card. */
  pageSize?: number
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
  pageSize = 30,
}: ActivityDrawerProps) {
  const [open, setOpen] = useState(false)

  // Deep link support — when a shared URL lands on a list screen with a
  // `#note-X` hash, auto-open the drawer so the timeline inside can scroll
  // to the target. Without this the drawer would stay closed and the hash
  // would be ignored.
  useEffect(() => {
    const openIfHashPresent = () => {
      if (/^#note-\d+$/.test(window.location.hash)) {
        setOpen(true)
      }
    }
    openIfHashPresent()
    window.addEventListener('hashchange', openIfHashPresent)
    return () => window.removeEventListener('hashchange', openIfHashPresent)
  }, [])

  return (
    <Sheet open={open} onOpenChange={setOpen}>
      <SheetTrigger asChild>
        <Button variant="outline" size="sm">
          <Activity className="h-4 w-4 mr-2" />
          {buttonLabel ?? 'Activity'}
        </Button>
      </SheetTrigger>
      <SheetContent
        side="right"
        className="w-full sm:max-w-lg p-0 flex flex-col"
      >
        <div className="flex-1 min-h-0 p-6">
          {open && (
            <ActivityTimeline
              sourceType={sourceType}
              sourceId={sourceId}
              contextLabel={contextLabel}
              pageSize={pageSize}
              embedded
            />
          )}
        </div>
      </SheetContent>
    </Sheet>
  )
}
