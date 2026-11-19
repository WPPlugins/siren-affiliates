import { useCallback, useEffect, useState } from 'react'

function storedChoice(): string | null {
  try {
    return window.localStorage.getItem('theme')
  } catch {
    return null
  }
}

function apply(dark: boolean) {
  document.documentElement.classList.toggle('dark', dark)
  try {
    window.localStorage.setItem('theme', dark ? 'dark' : 'light')
  } catch {
    // Kept for this page only.
  }
}

/**
 * The person's light or dark choice. It starts from the stored choice, else the
 * system preference. Only a call to `setIsDark` puts the `dark` class on the
 * page and stores the choice, so mounting this hook (opening the account menu
 * mounts the switch) changes and saves nothing. Siren Cloud's app applies the
 * stored or system theme at its root (`useAppliedTheme`).
 *
 * The admin sidebar passes `syncOnMount` to keep what it always did: apply and
 * store the starting theme as soon as it mounts.
 */
export function useTheme({ syncOnMount = false }: { syncOnMount?: boolean } = {}) {
  const [isDark, setDark] = useState(() => {
    if (typeof window !== 'undefined') {
      const stored = storedChoice()
      if (stored) return stored === 'dark'
      return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches
    }
    return false
  })

  useEffect(() => {
    if (syncOnMount) apply(isDark)
    // Only on mount. A later change goes through setIsDark.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const setIsDark = useCallback((value: boolean) => {
    setDark(value)
    apply(value)
  }, [])

  return { isDark, setIsDark }
}
