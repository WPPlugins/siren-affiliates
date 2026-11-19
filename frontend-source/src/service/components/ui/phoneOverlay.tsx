import { createContext, useContext, useEffect, useId, useState, type ReactNode, type RefObject } from 'react'
import { createPortal } from 'react-dom'
import * as DialogPrimitive from '@radix-ui/react-dialog'
import { ArrowLeft } from 'lucide-react'
import { cn } from '@service/components/lib/utils'

/**
 * Full-screen panels and dialogs on a phone, for the screens that ask.
 *
 * Only Siren Cloud's portal shell mounts the provider. Inside it, below the
 * `sm` breakpoint (640px, read with matchMedia), `SheetContent` and
 * `DialogContent` fill the screen and draw a back arrow named "Back" at the
 * top left in place of the X. Opening one pushes a history entry, so the
 * phone's back gesture closes it and leaves the page where it was. A content
 * that keeps its own history in the address, such as the org panel's `?org=`,
 * passes `phoneHistory={false}`.
 *
 * The back arrow and the title sit in a header bar pinned to the top
 * ({@link PhoneFrame}), and only what is under it scrolls, so the way back is
 * always on screen, however long the content runs.
 *
 * Outside the provider, and at `sm` and wider, both draw as they always have,
 * so the admin screens and WordPress never change.
 *
 * Packet pkt/1075-v2-phone-overlays.
 */
const PHONE_QUERY = '(max-width: 639px)'

const PhoneOverlayContext = createContext(false)

function readPhone(): boolean {
  return typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia(PHONE_QUERY).matches
}

export function PhoneOverlayProvider({ children }: { children: ReactNode }) {
  const [phone, setPhone] = useState(readPhone)

  useEffect(() => {
    if (typeof window.matchMedia !== 'function') return
    const query = window.matchMedia(PHONE_QUERY)
    const update = () => setPhone(query.matches)
    update()
    query.addEventListener?.('change', update)
    return () => query.removeEventListener?.('change', update)
  }, [])

  return <PhoneOverlayContext.Provider value={phone}>{children}</PhoneOverlayContext.Provider>
}

/** True inside the provider on a phone-width screen, when overlays fill the screen. */
// eslint-disable-next-line react-refresh/only-export-components -- the hook reads this file's context
export function usePhoneOverlay(): boolean {
  return useContext(PhoneOverlayContext)
}

/**
 * An entry whose overlay just unmounted. React's development double mount
 * unmounts and mounts an effect in one task, so the remount adopts the entry
 * instead of pushing a second one. Otherwise the entry comes out once the
 * task ends.
 */
let leaving: { id: string; adopted: boolean } | null = null

/**
 * Rendered inside an overlay's content, so it mounts only while the overlay is
 * open. It pushes one history entry, and closes the overlay (by clicking its
 * Back button) when the phone's back gesture pops it. Closing any other way
 * removes the entry again, so history stays as it was. Overlays stacked on
 * each other each own one entry, and a pop closes only the top one.
 */
export function PhoneHistory({ closeRef }: { closeRef: RefObject<HTMLElement | null> }) {
  const mountId = useId()
  useEffect(() => {
    let id = mountId
    if (leaving) {
      id = leaving.id
      leaving.adopted = true
      leaving = null
    } else {
      window.history.pushState({ ...(window.history.state ?? {}), phoneOverlay: id }, '')
    }
    let popped = false
    const onPop = (event: PopStateEvent) => {
      if (event.state?.phoneOverlay === id) return
      popped = true
      window.removeEventListener('popstate', onPop)
      closeRef.current?.click()
    }
    window.addEventListener('popstate', onPop)
    return () => {
      window.removeEventListener('popstate', onPop)
      if (popped) return
      const entry = { id, adopted: false }
      leaving = entry
      queueMicrotask(() => {
        if (leaving === entry) leaving = null
        if (!entry.adopted && window.history.state?.phoneOverlay === id) window.history.back()
      })
    }
  }, [mountId, closeRef])
  return null
}

/** The pinned bar's title slot. Set only inside {@link PhoneFrame}. */
const PhoneTitleContext = createContext<HTMLElement | null>(null)

/**
 * A dialog or panel title. Inside {@link PhoneFrame} it draws in the pinned
 * header bar, beside the back arrow. Anywhere else it draws where it is
 * written. Either way it is the content's one title, so the dialog keeps its
 * accessible name.
 */
export function PhoneTitle({ children }: { children: ReactNode }) {
  const slot = useContext(PhoneTitleContext)
  return slot === null ? <>{children}</> : createPortal(children, slot)
}

/** Whether a title is drawing in the pinned bar, so it can truncate to one line there. */
// eslint-disable-next-line react-refresh/only-export-components -- the hook reads this file's context
export function useInPhoneBar(): boolean {
  return useContext(PhoneTitleContext) !== null
}

const PHONE_BACK =
  'flex h-11 w-11 shrink-0 items-center justify-center rounded-full opacity-90 hover:bg-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-ring'

/**
 * What a full-screen overlay draws inside its content on a phone: a header
 * bar that stays pinned (the "Back" arrow, then the title), and under it the
 * scroll area that holds the children. `className` is the content's own, so
 * its layout (a flex column, no padding) applies to the scroll area.
 */
export function PhoneFrame({ backRef, className, children }: { backRef: RefObject<HTMLButtonElement>; className?: string; children: ReactNode }) {
  const [slot] = useState(() => document.createElement('div'))
  slot.className = 'min-w-0 flex-1 overflow-hidden'

  return (
    <PhoneTitleContext.Provider value={slot}>
      <div className="flex h-14 shrink-0 items-center gap-1 border-b bg-background px-2">
        <DialogPrimitive.Close ref={backRef} className={PHONE_BACK}>
          <ArrowLeft className="h-5 w-5" aria-hidden="true" />
          <span className="sr-only">Back</span>
        </DialogPrimitive.Close>
        <div
          className="contents"
          ref={(element) => {
            if (element !== null && slot.parentNode !== element) element.appendChild(slot)
          }}
        />
      </div>
      <div className={cn('min-h-0 flex-1 overflow-y-auto p-4', className)}>{children}</div>
    </PhoneTitleContext.Provider>
  )
}
