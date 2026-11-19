import { useEffect } from 'react'

const DARK_QUERY = '(prefers-color-scheme: dark)'

/** Whether the theme should be dark: the stored choice when there is one, else the system preference. */
function wantsDark(): boolean {
  let stored: string | null = null
  try {
    stored = window.localStorage.getItem('theme')
  } catch {
    // Storage can be blocked. Fall back to the system preference.
  }
  if (stored) return stored === 'dark'

  return typeof window.matchMedia === 'function' && window.matchMedia(DARK_QUERY)?.matches === true
}

/**
 * Puts the theme the person chose, or their system prefers, on the page.
 *
 * Mount it once, at the root of an app, so every screen follows the theme
 * whichever one a person opens first. It only reads: the stored choice is
 * written when a person flips a toggle, never here. It follows the system
 * while nothing is stored, and a choice stored in another tab.
 */
export function useAppliedTheme(): void {
  useEffect(() => {
    const apply = () => document.documentElement.classList.toggle('dark', wantsDark())
    apply()

    const media = typeof window.matchMedia === 'function' ? window.matchMedia(DARK_QUERY) : undefined
    media?.addEventListener?.('change', apply)
    window.addEventListener('storage', apply)

    return () => {
      media?.removeEventListener?.('change', apply)
      window.removeEventListener('storage', apply)
    }
  }, [])
}
