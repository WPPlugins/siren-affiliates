import { useCallback } from 'react'
import { useNavigate } from 'react-router-dom'
import { usePlatform } from '@service/contexts/platform'
import { wordPressCrossPageUrl } from '@platform/wordpress/wordPressPages'

/**
 * Goes to a route from code, as `Link` does from a press: in WordPress a
 * route another Siren page serves loads that page, and every other route
 * moves this page's router, so an editor's "Leave without saving?" still
 * holds it.
 */
export function useGoTo(): (to: string) => void {
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()

  return useCallback(
    (to: string) => {
      const otherPage = isWordPress ? wordPressCrossPageUrl(to) : null
      if (otherPage !== null) window.location.assign(otherPage)
      else navigate(to)
    },
    [isWordPress, navigate],
  )
}
