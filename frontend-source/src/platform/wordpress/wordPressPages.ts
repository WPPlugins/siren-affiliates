import { ENROLLER_WORDPRESS_PAGES } from '@service/screens/enrollers/enrollerLinks'

/**
 * Maps route prefixes to WordPress page slugs.
 * WordPressLink uses it to determine which WordPress admin page should handle a route.
 *
 * A route with no entry stays on the page the link sits on, which shows a
 * blank page for a route it has no screen for. Every route a screen links to
 * across pages needs its page here, in the editions whose server registers
 * that page. WordPressLink.routes.test.tsx checks the links the paid
 * screens make.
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
  ...(import.meta.env.FEATURE_CONDITION_SETS ? { '/condition-sets': 'siren_condition_sets' } : {}),
  // RegisterPlusAdminMenus, in Plus and Pro.
  ...(import.meta.env.FEATURE_COLLABORATOR_GROUPS ? { '/collaborator-groups': 'siren_collaborator_groups' } : {}),
  // A paid edition's own pages, which the free plugin's build leaves out.
  ...ENROLLER_WORDPRESS_PAGES,
}

/**
 * Determines the WordPress page slug for a given route.
 * Returns the appropriate page slug based on the route prefix, or null when
 * no page in this edition serves it.
 */
export function wordPressPageForRoute(route: string): string | null {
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
 * Gets the WordPress admin page parameter from the current URL.
 * Returns the 'page' query param (e.g., 'siren_programs', 'siren_collaborators')
 */
function getWordPressPageParam(): string {
  const params = new URLSearchParams(window.location.search)
  return params.get('page') || ''
}

/**
 * Builds a full WordPress admin URL with the route parameter.
 * Automatically switches to the correct WordPress page based on the route.
 */
export function buildWordPressUrl(to: string): string {
  const currentPage = getWordPressPageParam()
  if (!currentPage) {
    // Fallback for non-WordPress context (e.g., dev mode)
    return to
  }

  const targetPage = wordPressPageForRoute(to)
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
export function isCrossPageNavigation(route: string): boolean {
  const currentPage = getWordPressPageParam()
  const targetPage = wordPressPageForRoute(route)
  return !!(targetPage && targetPage !== currentPage)
}

/**
 * The full admin URL for a route another Siren page in wp-admin serves, such
 * as `/programs/5` from the Distributors page, or null for a route this page
 * serves, which its own router opens.
 */
export function wordPressCrossPageUrl(route: string): string | null {
  return isCrossPageNavigation(route) ? buildWordPressUrl(route) : null
}
