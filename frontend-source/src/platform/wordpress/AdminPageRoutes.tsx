import type { ReactNode } from 'react'
import { Route, Routes } from 'react-router-dom'
import { RouteFallback, UnavailableRouteLine } from './UnavailableRoute'

/**
 * The routes of one Siren page in wp-admin, such as Collaborators or
 * Programs. A route the page doesn't serve, such as a mistyped `&route=` or
 * a bookmark to a page this edition doesn't have, opens the page's own view
 * with one line above it, "The page you opened isn't available here.", as
 * the Siren page does, where it once showed a blank page. Every page's entry
 * renders its routes through this, so each behaves the same.
 */
export function AdminPageRoutes({ defaultRoute, children }: { defaultRoute: string, children: ReactNode }) {
  return (
    <>
      <UnavailableRouteLine className="mb-4" />
      <Routes>
        {children}
        <Route path="*" element={<RouteFallback defaultRoute={defaultRoute} unavailable />} />
      </Routes>
    </>
  )
}
