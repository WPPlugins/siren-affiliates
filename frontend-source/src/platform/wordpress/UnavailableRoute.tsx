import { Navigate, useLocation } from 'react-router-dom'
import { useTranslation } from '@service/i18n'

/**
 * Where a Siren page in wp-admin sends its own address and any route it
 * doesn't serve: its own view, at that view's own address. A route it
 * doesn't serve also leaves word for {@link UnavailableRouteLine}.
 *
 * The target is absolute on purpose. A relative one resolves against the
 * route that matched, and the catch-all matches the whole unknown route, so
 * `/programs/5` went to `/programs/5/import`, which matched the catch-all
 * again, and the address grew until the browser gave up.
 */
export function RouteFallback({ defaultRoute, unavailable = false }: { defaultRoute: string, unavailable?: boolean }) {
  return (
    <Navigate
      to={defaultRoute.startsWith('/') ? defaultRoute : `/${defaultRoute}`}
      state={unavailable ? { unavailable: true } : undefined}
      replace
    />
  )
}

/**
 * One line above the page's own view when the page was asked for a route it
 * doesn't serve, such as a bookmark to a page this edition doesn't have.
 */
export function UnavailableRouteLine({ className }: { className?: string }) {
  const { translate } = useTranslation()
  const state = useLocation().state as { unavailable?: boolean } | null

  if (!state?.unavailable) return null

  return <p className={className ? `text-sm text-muted-foreground ${className}` : 'text-sm text-muted-foreground'}>{translate('The page you opened isn\'t available here.')}</p>
}
