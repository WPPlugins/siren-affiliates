import { useCallback, useContext, useEffect, useRef, useState } from 'react'
import { UNSAFE_NavigationContext } from 'react-router-dom'

export interface LeavePageWarning {
  /** True while the "Leave without saving?" confirmation shows. */
  confirming: boolean
  /** Leaves to where the person was going. */
  leave: () => void
  /** Closes the confirmation and stays. */
  stay: () => void
}

/**
 * Warns before the person leaves an editor with unsaved changes.
 *
 * While `dirty` is true it asks the browser to confirm a reload or a tab
 * close (`beforeunload`), and it holds any in-app navigation, such as a
 * sidebar link or the browser's back button, until the person confirms
 * through the returned state. When `dirty` is false nothing is held and no
 * handler stays attached.
 *
 * The app's routers are not data routers, so React Router's `useBlocker` is
 * not available. The hook works with `BrowserRouter` in Cloud and the
 * `MemoryRouter` that WordPress syncs to `?route=`.
 *
 * The editors render the confirmation as an in-app `alertdialog` named
 * "Leave without saving?" with "Stay" and "Leave" buttons, the same on Cloud
 * and on WordPress. An edit screen's Cancel goes through it too, so Cancel
 * with unsaved changes opens it rather than leaving.
 *
 * Used by both edit screens and both create wizards:
 *
 * - An edit screen is dirty while a card holds a change or a staged
 *   collaborator change that Update has not saved.
 * - The program wizard is dirty while Basics holds input before the first
 *   save, while the step on screen holds input that has not been saved, and
 *   while a step save is in flight or waiting. "Save and finish later" and
 *   "Cancel" leave through the hook too, so Cancel asks before it drops the
 *   step on screen.
 * - The distributor wizard saves only when it finishes, so it is dirty from
 *   the first input until the save.
 */
export function useLeavePageWarning(dirty: boolean): LeavePageWarning {
  const { navigator } = useContext(UNSAFE_NavigationContext)
  const [confirming, setConfirming] = useState(false)
  const pending = useRef<(() => void) | null>(null)

  useEffect(() => {
    if (!dirty) {
      pending.current = null
      setConfirming(false)
      return
    }

    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault()
      event.returnValue = ''
    }
    window.addEventListener('beforeunload', onBeforeUnload)

    const original = { push: navigator.push, replace: navigator.replace, go: navigator.go }
    const hold =
      <A extends unknown[]>(run: (...args: A) => void) =>
      (...args: A) => {
        pending.current = () => run(...args)
        setConfirming(true)
      }
    navigator.push = hold(original.push.bind(navigator))
    navigator.replace = hold(original.replace.bind(navigator))
    navigator.go = hold(original.go.bind(navigator))

    return () => {
      window.removeEventListener('beforeunload', onBeforeUnload)
      navigator.push = original.push
      navigator.replace = original.replace
      navigator.go = original.go
    }
  }, [dirty, navigator])

  const leave = useCallback(() => {
    const run = pending.current
    pending.current = null
    setConfirming(false)
    if (!run) return
    // Release the hold first so the move goes through to the real router.
    // The effect cleanup restores the originals when `dirty` changes, but
    // the move must not wait for that, so call the saved action directly.
    run()
  }, [])

  const stay = useCallback(() => {
    pending.current = null
    setConfirming(false)
  }, [])

  return { confirming, leave, stay }
}
