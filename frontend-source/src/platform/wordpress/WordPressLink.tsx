import { forwardRef, MouseEvent, useCallback } from 'react'
import { useNavigate } from 'react-router-dom'

interface WordPressLinkProps extends React.AnchorHTMLAttributes<HTMLAnchorElement> {
  to: string
  replace?: boolean
  children: React.ReactNode
}

/**
 * Maps route prefixes to WordPress page slugs.
 * Used to determine which WordPress admin page should handle a route.
 */
const ROUTE_TO_PAGE_MAP: Record<string, string> = {
  '/collaborators': 'siren_collaborators',
  '/conversions': 'siren_conversions',
  '/customers': 'siren_customers',
  '/engagements': 'siren_engagements',
  '/events': 'siren_events',
  '/fulfillments': 'siren_fulfillments',
  '/obligations': 'siren_obligations',
  '/programs': 'siren_programs',
  '/coupon-codes': 'siren_coupon_codes',
  '/transactions': 'siren_transactions',
  // The Programs and Distributors pages host the import screen and one import's
  // progress, but only the main menu page lists every import.
  '/import/imports': 'siren_main_menu',
  // Pages only the editions that ship these domains register.
  ...(import.meta.env.FEATURE_DISTRIBUTORS ? { '/distributors': 'siren_distributors' } : {}),
  ...(import.meta.env.FEATURE_PROGRAM_GROUPS ? { '/program-groups': 'siren_program_groups' } : {}),
}

/**
 * Gets the WordPress admin page parameter from the current URL.
 * Returns the 'page' query param (e.g., 'siren_programs', 'siren_collaborators')
 */
function getWordPressPageParam(): string {
  const params = new URLSearchParams(window.location.search)
  return params.get('page') || ''
}

/**
 * Determines the WordPress page slug for a given route.
 * Returns the appropriate page slug based on the route prefix.
 */
function getPageForRoute(route: string): string | null {
  // Strip query string before matching route prefix
  const routePath = route.split(/[?#]/)[0]
  for (const [prefix, page] of Object.entries(ROUTE_TO_PAGE_MAP)) {
    if (routePath === prefix || routePath.startsWith(prefix + '/')) {
      return page
    }
  }
  return null
}

/**
 * Builds a full WordPress admin URL with the route parameter.
 * Automatically switches to the correct WordPress page based on the route.
 */
function buildWordPressUrl(to: string): string {
  const currentPage = getWordPressPageParam()
  if (!currentPage) {
    // Fallback for non-WordPress context (e.g., dev mode)
    return to
  }

  const targetPage = getPageForRoute(to)
  const url = new URL(window.location.href)

  // If the route targets a different WordPress page, update the page param
  if (targetPage && targetPage !== currentPage) {
    url.searchParams.set('page', targetPage)
  }

  // A hash, such as a note's, belongs on the page's own URL. The route alone goes in the query.
  const [route, hash] = to.split('#')
  url.searchParams.set('route', route)
  url.hash = hash ? `#${hash}` : ''
  return url.toString()
}

/**
 * Checks if a route targets a different WordPress page than the current one.
 */
function isCrossPageNavigation(route: string): boolean {
  const currentPage = getWordPressPageParam()
  const targetPage = getPageForRoute(route)
  return !!(targetPage && targetPage !== currentPage)
}

/**
 * A Link component for WordPress that generates proper URLs for navigation.
 *
 * - For same-page links: Uses React Router's navigate() for SPA navigation
 * - For cross-page links: Does a full page load to switch WordPress pages
 * - For middle-click/Ctrl+click: Generates full WordPress admin URL with ?route= param
 *
 * This allows users to navigate between different Siren pages and open links in new tabs.
 */
export const WordPressLink = forwardRef<HTMLAnchorElement, WordPressLinkProps>(
  function WordPressLink({ to, replace = false, children, onClick, target, ...props }, ref) {
    const navigate = useNavigate()

    const handleClick = useCallback(
      (e: MouseEvent<HTMLAnchorElement>) => {
        // Call any additional onClick handler
        if (onClick) {
          onClick(e)
        }

        // Don't handle if default was prevented
        if (e.defaultPrevented) {
          return
        }

        // A link meant for another tab stays with the browser
        if (target && target !== '_self') {
          return
        }

        // Only handle left-clicks without modifier keys
        if (
          e.button === 0 && // Left click
          !e.metaKey && // Not Cmd (Mac)
          !e.ctrlKey && // Not Ctrl
          !e.shiftKey && // Not Shift
          !e.altKey // Not Alt
        ) {
          // For cross-page navigation, let the browser do a full page load
          if (isCrossPageNavigation(to)) {
            // Don't prevent default - let the browser navigate to the href
            return
          }

          // For same-page navigation, use SPA navigation
          e.preventDefault()
          navigate(to, { replace })
        }
        // For middle-click, Ctrl+click, etc., let the browser handle it
        // The href attribute will be the full WordPress URL
      },
      [to, replace, target, navigate, onClick]
    )

    return (
      <a
        ref={ref}
        href={buildWordPressUrl(to)}
        onClick={handleClick}
        target={target}
        {...props}
      >
        {children}
      </a>
    )
  }
)
