import { useEffect, useState } from 'react'
import { MemoryRouter, useLocation, useNavigate } from 'react-router-dom'
import { PlatformProvider, type PlatformCapabilities, type Tier } from '@service/contexts/platform'
import { WordPressTranslationProvider } from './WordPressTranslationProvider'

const ROUTE_PARAM = 'route'

/**
 * Gets the initial route from URL query parameter
 */
function getInitialRoute(defaultRoute: string): string {
  const params = new URLSearchParams(window.location.search)
  return params.get(ROUTE_PARAM) || defaultRoute
}

/**
 * Updates the URL query parameter without page reload
 */
function updateUrlParam(route: string): void {
  const url = new URL(window.location.href)
  if (route === '/' || route === '') {
    url.searchParams.delete(ROUTE_PARAM)
  } else {
    url.searchParams.set(ROUTE_PARAM, route)
  }
  window.history.replaceState({}, '', url.toString())
}

/**
 * Syncs React Router location with URL query parameter
 */
function RouterSync({ defaultRoute }: { defaultRoute: string }) {
  const location = useLocation()
  const navigate = useNavigate()

  // Sync URL changes back to router (for browser back/forward)
  useEffect(() => {
    const handlePopState = () => {
      const route = getInitialRoute(defaultRoute)
      if (route !== location.pathname) {
        navigate(route, { replace: true })
      }
    }
    window.addEventListener('popstate', handlePopState)
    return () => window.removeEventListener('popstate', handlePopState)
  }, [location.pathname, navigate, defaultRoute])

  // Sync router changes to URL (include search params so filters are preserved)
  useEffect(() => {
    updateUrlParam(location.pathname + location.search)
  }, [location.pathname, location.search])

  return null
}

interface WordPressRouterProps {
  children: React.ReactNode
  defaultRoute?: string
  tier?: Tier
  capabilities?: PlatformCapabilities
}

/**
 * A router for WordPress that syncs with URL query parameters.
 *
 * Usage: ?page=siren_programs&route=/programs/123
 *
 * This allows deep linking to specific screens within WordPress admin.
 */
export function WordPressRouter({ children, defaultRoute = '/', tier, capabilities }: WordPressRouterProps) {
  const [initialRoute] = useState(() => getInitialRoute(defaultRoute))
  // The plugin tier is injected via wp_localize_script (SIREN_TIER_ACTIVE); fall
  // back to it so every WordPress mount knows the install's plan.
  const resolvedTier = tier ?? (window.sirenConfig?.tier as Tier | undefined)

  return (
    <PlatformProvider platform="wordpress" tier={resolvedTier} capabilities={capabilities}>
      <WordPressTranslationProvider>
        <MemoryRouter initialEntries={[initialRoute]}>
          <RouterSync defaultRoute={defaultRoute} />
          {children}
        </MemoryRouter>
      </WordPressTranslationProvider>
    </PlatformProvider>
  )
}
