import { Navigate, useLocation } from 'react-router-dom'

interface RedirectKeepingQueryProps {
  /** The path to send the reader to. */
  to: string
}

/**
 * Replaces the current route with another path and keeps the query string
 * and hash.
 *
 * An old link such as `/import-recipe?recipe=...` carries everything the new
 * screen needs in its query string. A plain `<Navigate>` to the new path
 * drops it, and the reader lands on an empty screen.
 */
export function RedirectKeepingQuery({ to }: RedirectKeepingQueryProps) {
  const { search, hash } = useLocation()

  return <Navigate to={{ pathname: to, search, hash }} replace />
}
