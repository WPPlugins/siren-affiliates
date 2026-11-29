import { CirclePlus, SlidersHorizontal, Target, Gift } from 'lucide-react'
import { supports } from '@core/constants/features'
import { ENROLLER_MENU_PAGES } from '@service/screens/enrollers/enrollerLinks'

/**
 * The pages a platform adds to the menu, each off unless it says so. Siren
 * Cloud turns on the ones its build and the person's session allow, so the
 * demo and dev apps keep the menu the build gives them.
 */
export interface SidebarPageFlags {
  showProperties: boolean
  showCouponCodes: boolean
  showProducts: boolean
  showCustomers: boolean
  showApplicationForms: boolean
  showNotifications: boolean
  showApplications: boolean
  showCurrencies: boolean
}

export interface SidebarPage {
  to: string
  label: string
  shows: (flags: SidebarPageFlags) => boolean
}

export interface SidebarGroup {
  key: string
  label: string
  icon: React.ComponentType<{ className?: string }>
  pages: SidebarPage[]
}

/**
 * The menu's four groups, named for what a person is doing: create the setup,
 * manage the people, track what happened and reward it, with the pages in each
 * in order. A group row only opens and closes. Every page is its own link.
 *
 * Properties and Currencies are settings, so they live in the account menu
 * (see `ACCOUNT_MENU_PAGES`), not here.
 *
 * Coupon codes and Products list every Property's codes and products, so they
 * show only where Properties does.
 */
export const SIDEBAR_GROUPS: SidebarGroup[] = [
  {
    key: 'create',
    label: 'Create',
    icon: CirclePlus,
    pages: [
      { to: '/programs', label: 'Programs', shows: () => !!supports.programs },
      { to: '/distributors', label: 'Distributors', shows: () => !!supports.distributors },
      { to: '/application-forms', label: 'Application forms', shows: (flags) => flags.showApplicationForms },
      { to: '/notifications', label: 'Notifications', shows: (flags) => flags.showNotifications },
      ...ENROLLER_MENU_PAGES,
    ],
  },
  {
    key: 'manage',
    label: 'Manage',
    icon: SlidersHorizontal,
    pages: [
      { to: '/collaborators', label: 'Collaborators', shows: () => !!supports.collaborators },
      { to: '/applications', label: 'Applications', shows: (flags) => flags.showApplications },
    ],
  },
  {
    key: 'track',
    label: 'Track',
    icon: Target,
    pages: [
      { to: '/events', label: 'Events', shows: () => !!supports.engagements },
      { to: '/engagements', label: 'Engagements', shows: () => !!supports.engagements },
      { to: '/metrics', label: 'Metrics', shows: () => !!supports.distributors },
      { to: '/conversions', label: 'Conversions', shows: () => !!supports.conversions },
      { to: '/transactions', label: 'Transactions', shows: () => !!supports.transactions },
      { to: '/customers', label: 'Customers', shows: (flags) => flags.showCustomers },
      { to: '/products', label: 'Products', shows: (flags) => flags.showProperties && flags.showProducts },
      { to: '/coupon-codes', label: 'Coupon codes', shows: (flags) => flags.showProperties && flags.showCouponCodes },
    ],
  },
  {
    key: 'reward',
    label: 'Reward',
    icon: Gift,
    pages: [
      { to: '/obligations', label: 'Obligations', shows: () => !!supports.obligations },
      { to: '/fulfillments', label: 'Fulfillments', shows: () => !!supports.fulfillments },
    ],
  },
]

/**
 * The groups one person sees. Each keeps the pages the build and the
 * platform show and `navItemFilter` allows. A group with no pages left drops
 * out.
 */
export function visibleGroups(
  flags: SidebarPageFlags,
  navItemFilter?: (to: string) => boolean
): SidebarGroup[] {
  return SIDEBAR_GROUPS
    .map((group) => ({
      ...group,
      pages: group.pages.filter((page) => page.shows(flags) && (navItemFilter ? navItemFilter(page.to) : true)),
    }))
    .filter((group) => group.pages.length > 0)
}

/** Whether a page is the one open, or the open page is under it, such as a record of that list. */
export function isPageActive(pathname: string, to: string): boolean {
  return pathname === to || pathname.startsWith(to + '/')
}
