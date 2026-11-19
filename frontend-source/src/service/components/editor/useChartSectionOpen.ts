import { useCallback, useState } from 'react'

function readStored(storageKey: string): boolean | null {
  try {
    const stored = window.localStorage.getItem(storageKey)
    return stored === 'open' ? true : stored === 'closed' ? false : null
  } catch {
    return null
  }
}

function writeStored(storageKey: string, open: boolean): void {
  try {
    window.localStorage.setItem(storageKey, open ? 'open' : 'closed')
  } catch {
    // Storage can be blocked. The section still opens and closes for this visit.
  }
}

/**
 * Whether an editor's chart section is open, remembered in this browser under
 * `storageKey`, and `defaultOpen` with nothing stored. `setOpen` is the
 * person's choice and is remembered. `reveal` opens the section for the
 * screen's own reasons, such as a step that needs an answer, without
 * remembering it, and never closes it.
 */
export function useChartSectionOpen(storageKey: string, defaultOpen: boolean) {
  const [open, setOpenState] = useState(() => readStored(storageKey) ?? defaultOpen)

  const setOpen = useCallback(
    (next: boolean) => {
      setOpenState(next)
      writeStored(storageKey, next)
    },
    [storageKey],
  )
  const reveal = useCallback(() => setOpenState(true), [])

  return { open, setOpen, reveal }
}
