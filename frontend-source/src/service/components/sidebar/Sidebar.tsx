import { useState, useEffect, useRef } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import {
  UsersRound,
  Building2,
  Bell,
  CreditCard,
  Moon,
  Sun,
  LogOut,
  Code,
  ArrowLeftRight,
  Plug,
  Globe,
  Coins,
  PanelLeftClose,
  PanelLeftOpen,
  Compass,
} from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import {
  Button,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  TooltipProvider,
} from '@service/components/ui'
import { OrgMark } from '@service/components/OrgMark'
import { AccountMenu, RailTooltip, ThemeToggleItem, useTheme } from '@service/components/account-menu'
import { BrandLink } from './BrandLink'
import { SIDEBAR_ID } from './constants'
import { visibleGroups } from './groups'
import { CountPill, GroupNav, type NavBadges } from './GroupNav'
import sirenLogoDark from '@/assets/siren-logo.svg'
import sirenLogoLight from '@/assets/siren-logo-light-mode.svg'

/** Below this width the sidebar is a drawer. Matches Tailwind's md breakpoint. */
const NARROW_QUERY = '(max-width: 767px)'

/** Where the browser keeps whether the person collapsed the sidebar to icons. */
export const COLLAPSED_STORAGE_KEY = 'siren_sidebar_collapsed'

/** True while the viewport is narrower than the md breakpoint. */
function useIsNarrowViewport(): boolean {
  const read = () => typeof window !== 'undefined' && typeof window.matchMedia === 'function'
    ? window.matchMedia(NARROW_QUERY).matches
    : false
  const [isNarrow, setIsNarrow] = useState(read)

  useEffect(() => {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return

    const query = window.matchMedia(NARROW_QUERY)
    const onChange = () => setIsNarrow(query.matches)
    onChange()
    query.addEventListener('change', onChange)

    return () => query.removeEventListener('change', onChange)
  }, [])

  return isNarrow
}

/**
 * The person's choice to collapse the sidebar to icons, kept for their next
 * visit. A browser that refuses storage, such as a private window, keeps it
 * for this page only.
 */
function useCollapsedPreference(): [boolean, (value: boolean) => void] {
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return window.localStorage.getItem(COLLAPSED_STORAGE_KEY) === '1'
    } catch {
      return false
    }
  })

  const remember = (value: boolean) => {
    setCollapsed(value)
    try {
      window.localStorage.setItem(COLLAPSED_STORAGE_KEY, value ? '1' : '0')
    } catch {
      // Kept for this page only.
    }
  }

  return [collapsed, remember]
}

/**
 * An organization the current user belongs to, as shown in the org
 * switcher. Owned by the service layer — platform auth modules (SaaS)
 * import this shape rather than the sidebar depending on a platform.
 */
export interface OrgMembership {
  orgId: number
  orgName: string
  orgSlug: string
  role: string
  /** The org's logo, from its central row. Null or absent and the switcher shows its initials. */
  orgLogoUrl?: string | null
}

export interface SidebarProps {
  currentOrgName?: string
  currentOrgId?: number
  userEmail?: string
  memberships?: OrgMembership[]
  /**
   * A count beside each other org in the switcher, keyed by org id: what that
   * org's own sidebar counts would show this person there. An org with no
   * entry, or zero, shows nothing.
   */
  orgBadges?: Record<number, number>
  onSwitchOrg?: (orgId: number) => void
  onSignOut?: () => void
  /**
   * Badges beside pages, keyed by route path. A number is a count, such as
   * how many applications wait. A closed group adds up its pages' counts,
   * and the collapsed rail shows a dot. Text is a label, such as the plan a
   * page needs in the demo.
   */
  navBadges?: NavBadges
  /** Hide the account/org switcher section */
  hideAccount?: boolean
  /** Extra content rendered in the bottom section, above the account menu */
  footerContent?: React.ReactNode
  /**
   * Optional runtime gate applied on top of each page's build-time flag,
   * keyed by route path. Lets a platform hide pages the current session
   * isn't entitled to (SaaS entitlements) without the shared sidebar knowing
   * anything about entitlements. Absent → every built page shows.
   */
  navItemFilter?: (to: string) => boolean
  /**
   * Show Properties in the account menu. Siren Cloud turns it on. The other
   * apps have no Properties, so it is off by default.
   */
  showProperties?: boolean
  /**
   * Show Products and Coupon codes under Track. They
   * list every Property's products and codes, with a filter for each
   * Property. Siren Cloud turns on the ones the person may open, whichever
   * integrations the org runs.
   */
  showCouponCodes?: boolean
  showProducts?: boolean
  /**
   * Show Customers under Track. It lists the org's customers from every
   * store. Siren Cloud turns it on whichever integrations the org runs.
   */
  showCustomers?: boolean
  /**
   * Show Application forms under Create, after Distributors. Siren Cloud
   * turns it on where the forms route exists. The other apps have none.
   */
  showApplicationForms?: boolean
  /**
   * Show Notifications under Create, after Application forms. Siren Cloud
   * turns it on for admins. The other apps have no such page.
   */
  showNotifications?: boolean
  /**
   * Show Applications under Manage, after Collaborators. The platform
   * turns it on where the applications inbox exists, and passes how many
   * wait as a count in `navBadges` under `/applications`.
   */
  showApplications?: boolean
  /**
   * Show Currencies in the account menu. Siren Cloud turns it on
   * where custom currencies are built, and its `navItemFilter` hides it on a
   * plan without them. WordPress manages currencies from a dialog instead.
   */
  showCurrencies?: boolean
  /** Show the org member-management link in the account menu (admins only). */
  canManageMembers?: boolean
  /** Show the Organization link, where the org is renamed, in the account menu (Siren Cloud admins only). */
  canManageOrganization?: boolean
  /** Show Email preferences in the account menu, the person's own emails (every Siren Cloud team member). */
  showEmailPreferences?: boolean
  /** Show the usage-billing settings link in the account menu (SaaS admins only). */
  canManageBilling?: boolean
  /** Show the Export tab of Import & Export and the Logs tab of Developer (admins and platform managers). */
  canUseSiteTools?: boolean
  /**
   * Show the API keys link in the account menu. On by default, since most
   * platforms have no role that lacks it. The SaaS turns it off for anyone
   * who is not an org admin.
   */
  canManageApiKeys?: boolean
  /** Show the Webhooks tab of Developer. On by default. */
  canManageWebhooks?: boolean
  /**
   * Limits the sidebar to Integrations, Properties, Billing & Usage and a "Choose a plan"
   * link that opens this address. Siren Cloud sets it for an admin whose org
   * has no plan, since the rest of the app is locked for that session.
   */
  choosePlanUrl?: string
  /**
   * Whether the drawer is open. Only read below the md breakpoint, and only
   * when `onMobileClose` is passed.
   */
  mobileOpen?: boolean
  /**
   * Called when the drawer should close: a link was followed, the overlay was
   * pressed, or Escape was pressed. Passing it is what makes the sidebar a
   * drawer on a narrow screen. The platform renders the button that opens it.
   */
  onMobileClose?: () => void
  /** Holds the account menu open, for the product tour. */
  accountMenuOpen?: boolean
  /** Content at the very top of the account menu, above the account section. */
  accountMenuTop?: React.ReactNode
  /** Starts the product tour. With it, the account menu offers "Take the tour". */
  onStartTour?: () => void
}

/** The theme switch, for an app with no account menu to hold it. */
function ThemeToggle({ isCollapsed, isDark, setIsDark }: { isCollapsed: boolean; isDark: boolean; setIsDark: (value: boolean) => void }) {
  const { translate } = useTranslation()
  const label = isDark ? translate('Light mode') : translate('Dark mode')
  const Icon = isDark ? Sun : Moon

  return (
    <RailTooltip label={label} show={isCollapsed}>
      <Button
        variant="ghost"
        size="sm"
        onClick={() => setIsDark(!isDark)}
        aria-label={isCollapsed ? label : undefined}
        className={cn('h-8 w-full text-[13px] font-normal text-muted-foreground', isCollapsed ? 'justify-center px-0' : 'justify-start px-2.5')}
      >
        <Icon className="h-4 w-4" />
        {!isCollapsed && <span className="ml-1">{label}</span>}
      </Button>
    </RailTooltip>
  )
}

function OrgSwitcher({
  isCollapsed,
  currentOrgName,
  currentOrgId,
  userEmail,
  memberships,
  orgBadges,
  onSwitchOrg,
  onSignOut,
  canManageMembers,
  canManageOrganization,
  showEmailPreferences,
  canManageBilling,
  canManageApiKeys = true,
  canManageWebhooks = true,
  canUseSiteTools,
  choosePlanUrl,
  showProperties,
  showCurrencies,
  navItemFilter,
  isDark,
  setIsDark,
  forceOpen = false,
  onStartTour,
  menuTop,
}: {
  isCollapsed: boolean
  currentOrgName?: string
  currentOrgId?: number
  userEmail?: string
  memberships?: OrgMembership[]
  orgBadges?: Record<number, number>
  onSwitchOrg?: (orgId: number) => void
  onSignOut?: () => void
  canManageMembers?: boolean
  canManageOrganization?: boolean
  showEmailPreferences?: boolean
  canManageBilling?: boolean
  canManageApiKeys?: boolean
  canManageWebhooks?: boolean
  canUseSiteTools?: boolean
  choosePlanUrl?: string
  showProperties?: boolean
  showCurrencies?: boolean
  navItemFilter?: (to: string) => boolean
  isDark: boolean
  setIsDark: (value: boolean) => void
  forceOpen?: boolean
  onStartTour?: () => void
  menuTop?: React.ReactNode
}) {
  const navigate = useNavigate()
  const { translate } = useTranslation()
  // Developer holds API keys, Webhooks and Logs. It shows while the person may open one of them.
  const showDeveloper = canManageApiKeys || canManageWebhooks || canUseSiteTools
  const otherOrgs = (memberships ?? []).filter((m) => m.orgId !== currentOrgId)
  const currentOrgLogoUrl = (memberships ?? []).find((m) => m.orgId === currentOrgId)?.orgLogoUrl
  const accountName = currentOrgName ?? translate('Account')
  // Properties and Currencies are settings, so they sit here with the rest.
  const allowed = (to: string) => (navItemFilter ? navItemFilter(to) : true)
  const showPropertiesLink = showProperties === true && allowed('/properties')
  const showCurrenciesLink = showCurrencies === true && allowed('/currencies')

  return (
    <AccountMenu
      isCollapsed={isCollapsed}
      name={accountName}
      initial={(currentOrgName ?? 'S')[0]}
      logoUrl={currentOrgLogoUrl}
      title={currentOrgName ?? 'Siren'}
      subtitle={userEmail}
      forceOpen={forceOpen}
      menuTop={menuTop}
    >
        {otherOrgs.length > 0 && (
          <>
            <DropdownMenuSeparator />
            <DropdownMenuLabel className="text-xs text-muted-foreground">
              {translate('Switch organization')}
            </DropdownMenuLabel>
            {otherOrgs.map((m) => (
              <DropdownMenuItem
                key={m.orgId}
                onClick={() => onSwitchOrg?.(m.orgId)}
                className="cursor-pointer"
              >
                <OrgMark orgName={m.orgName} logoUrl={m.orgLogoUrl} size="switcher" />
                <span className="ml-2 truncate">{m.orgName}</span>
                {(orgBadges?.[m.orgId] ?? 0) > 0 && <CountPill count={orgBadges![m.orgId]} label="need attention" />}
              </DropdownMenuItem>
            ))}
          </>
        )}

        <DropdownMenuSeparator />
        <DropdownMenuLabel className="text-xs text-muted-foreground">
          {translate('Settings')}
        </DropdownMenuLabel>
        {choosePlanUrl ? (
          <>
            <DropdownMenuItem onClick={() => navigate('/settings/integrations')} className="cursor-pointer" data-tour-account="/settings/integrations" data-tour="account-link-settings-integrations">
              <Plug className="h-4 w-4" />
              <span className="ml-2">{translate('Integrations')}</span>
            </DropdownMenuItem>
            {showProperties && (
              <DropdownMenuItem onClick={() => navigate('/properties')} className="cursor-pointer" data-tour-account="/properties" data-tour="account-link-properties">
                <Globe className="h-4 w-4" />
                <span className="ml-2">{translate('Properties')}</span>
              </DropdownMenuItem>
            )}
            {canManageBilling && (
              <DropdownMenuItem onClick={() => navigate('/settings/billing')} className="cursor-pointer" data-tour-account="/settings/billing" data-tour="account-link-settings-billing">
                <CreditCard className="h-4 w-4" />
                <span className="ml-2">{translate('Billing & Usage')}</span>
              </DropdownMenuItem>
            )}
            <DropdownMenuItem asChild className="cursor-pointer">
              <a href={choosePlanUrl} target="_blank" rel="noreferrer">
                <CreditCard className="h-4 w-4" />
                <span className="ml-2">{translate('Choose a plan')}</span>
              </a>
            </DropdownMenuItem>
          </>
        ) : (
          <>
        <DropdownMenuItem onClick={() => navigate('/settings/integrations')} className="cursor-pointer" data-tour-account="/settings/integrations" data-tour="account-link-settings-integrations">
          <Plug className="h-4 w-4" />
          <span className="ml-2">{translate('Integrations')}</span>
        </DropdownMenuItem>
        {showPropertiesLink && (
          <DropdownMenuItem onClick={() => navigate('/properties')} className="cursor-pointer" data-tour-account="/properties" data-tour="account-link-properties">
            <Globe className="h-4 w-4" />
            <span className="ml-2">{translate('Properties')}</span>
          </DropdownMenuItem>
        )}
        {showCurrenciesLink && (
          <DropdownMenuItem onClick={() => navigate('/currencies')} className="cursor-pointer" data-tour-account="/currencies" data-tour="account-link-currencies">
            <Coins className="h-4 w-4" />
            <span className="ml-2">{translate('Currencies')}</span>
          </DropdownMenuItem>
        )}
        {canManageOrganization && (
          <DropdownMenuItem onClick={() => navigate('/settings/organization')} className="cursor-pointer" data-tour-account="/settings/organization" data-tour="account-link-settings-organization">
            <Building2 className="h-4 w-4" />
            <span className="ml-2">{translate('Organization')}</span>
          </DropdownMenuItem>
        )}
        {canManageMembers && (
          <DropdownMenuItem onClick={() => navigate('/settings/members')} className="cursor-pointer" data-tour-account="/settings/members" data-tour="account-link-settings-members">
            <UsersRound className="h-4 w-4" />
            <span className="ml-2">{translate('Members')}</span>
          </DropdownMenuItem>
        )}
        {showEmailPreferences && (
          <DropdownMenuItem onClick={() => navigate('/settings/notifications/preferences')} className="cursor-pointer">
            <Bell className="h-4 w-4" />
            <span className="ml-2">{translate('Email preferences')}</span>
          </DropdownMenuItem>
        )}
        {canManageBilling && (
          <DropdownMenuItem onClick={() => navigate('/settings/billing')} className="cursor-pointer" data-tour-account="/settings/billing" data-tour="account-link-settings-billing">
            <CreditCard className="h-4 w-4" />
            <span className="ml-2">{translate('Billing & Usage')}</span>
          </DropdownMenuItem>
        )}
        {showDeveloper && (
          <DropdownMenuItem onClick={() => navigate('/settings/developer')} className="cursor-pointer" data-tour-account="/settings/developer" data-tour="account-link-settings-developer">
            <Code className="h-4 w-4" />
            <span className="ml-2">{translate('Developer')}</span>
          </DropdownMenuItem>
        )}
        {allowed('/import') && (
          <DropdownMenuItem onClick={() => navigate('/import')} className="cursor-pointer" data-tour-account="/import" data-tour="account-link-import">
            <ArrowLeftRight className="h-4 w-4" />
            <span className="ml-2">{translate('Import & Export')}</span>
          </DropdownMenuItem>
        )}
          </>
        )}
        {onStartTour && (
          <>
            <DropdownMenuSeparator />
            <DropdownMenuItem onClick={() => onStartTour()} className="cursor-pointer" data-tour-account="tour">
              <Compass className="h-4 w-4" />
              <span className="ml-2">{translate('Take the tour')}</span>
            </DropdownMenuItem>
          </>
        )}
        <DropdownMenuSeparator />
        <ThemeToggleItem isDark={isDark} setIsDark={setIsDark} />
        <DropdownMenuItem onClick={() => onSignOut?.()} className="cursor-pointer text-destructive focus:text-destructive">
          <LogOut className="h-4 w-4" />
          <span className="ml-2">{translate('Sign out')}</span>
        </DropdownMenuItem>
    </AccountMenu>
  )
}

export function Sidebar({
  currentOrgName,
  currentOrgId,
  userEmail,
  memberships,
  orgBadges,
  onSwitchOrg,
  onSignOut,
  navBadges,
  hideAccount,
  footerContent,
  navItemFilter,
  canManageMembers,
  canManageOrganization,
  showEmailPreferences,
  canManageBilling,
  canManageApiKeys,
  canManageWebhooks,
  showProperties,
  showCouponCodes,
  showProducts,
  showCustomers,
  showApplicationForms,
  showNotifications,
  showApplications,
  showCurrencies,
  canUseSiteTools,
  choosePlanUrl,
  mobileOpen = false,
  onMobileClose,
  accountMenuOpen = false,
  accountMenuTop,
  onStartTour,
}: SidebarProps) {
  const [collapsedPreference, setIsCollapsed] = useCollapsedPreference()
  const { isDark, setIsDark } = useTheme({ syncOnMount: true })
  const { translate } = useTranslation()
  const location = useLocation()

  // A platform that passes onMobileClose gets a sidebar that turns into an
  // off-canvas drawer below the md breakpoint. Without it the sidebar keeps
  // its fixed width at every size, as the demo and dev apps expect.
  const isDrawerCapable = onMobileClose !== undefined
  const isNarrow = useIsNarrowViewport()
  const isDrawer = isDrawerCapable && isNarrow

  // The drawer always shows its labels. Collapsing to icons is a desktop choice.
  const isCollapsed = collapsedPreference && !isDrawer

  // Following a link in the drawer goes to the page, so the drawer gets out of the way.
  const closeRef = useRef(onMobileClose)
  closeRef.current = onMobileClose
  useEffect(() => {
    closeRef.current?.()
  }, [location.pathname])

  // Escape closes the drawer, as it closes any other overlay.
  useEffect(() => {
    if (!isDrawer || !mobileOpen) return

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') closeRef.current?.()
    }
    document.addEventListener('keydown', onKeyDown)

    return () => document.removeEventListener('keydown', onKeyDown)
  }, [isDrawer, mobileOpen])

  const groups = choosePlanUrl
    ? []
    : visibleGroups(
        {
          showProperties: showProperties === true,
          showCouponCodes: showCouponCodes === true,
          showProducts: showProducts === true,
          showCustomers: showCustomers === true,
          showApplicationForms: showApplicationForms === true,
          showNotifications: showNotifications === true,
          showApplications: showApplications === true,
          showCurrencies: showCurrencies === true,
        },
        navItemFilter
      )
  const collapseLabel = isCollapsed ? translate('Expand sidebar') : translate('Collapse sidebar')

  return (
    <TooltipProvider>
    {isDrawer && mobileOpen && (
      <div
        className="fixed inset-0 z-40 bg-black/50 md:hidden"
        data-testid="sidebar-overlay"
        aria-hidden="true"
        onClick={() => onMobileClose?.()}
      />
    )}
    <aside
      id={SIDEBAR_ID}
      aria-label={translate('Main navigation')}
      className={cn(
        'bg-card border-r flex flex-col flex-shrink-0',
        isDrawerCapable
          ? cn(
              // Below md: a drawer that slides in over the page. A closed
              // drawer is invisible, which also takes its links out of the
              // tab order. From md up: the ordinary sticky sidebar.
              'fixed inset-y-0 left-0 z-50 w-64 max-w-[85vw] transition-[transform,visibility,width] duration-300',
              'md:sticky md:top-0 md:z-auto md:h-screen md:max-w-none md:translate-x-0 md:visible',
              mobileOpen ? 'translate-x-0 visible' : '-translate-x-full invisible',
              isCollapsed ? 'md:w-16' : 'md:w-56'
            )
          : cn('h-screen sticky top-0 transition-all duration-300', isCollapsed ? 'w-16' : 'w-56')
      )}
    >
      {/* Logo, and the button that collapses the sidebar to icons */}
      <div className={cn(
        'h-12 flex flex-shrink-0 items-center border-b px-3',
        isCollapsed ? 'justify-center' : 'gap-2'
      )}>
        {isCollapsed ? (
          <RailTooltip label={collapseLabel} show>
            <Button
              variant="ghost"
              size="icon"
              onClick={() => setIsCollapsed(false)}
              aria-label={collapseLabel}
              className="h-8 w-8 text-muted-foreground"
            >
              <PanelLeftOpen className="h-4 w-4" />
            </Button>
          </RailTooltip>
        ) : (
          <>
            {/* On the dashboard already, the path doesn't change, so the drawer is closed here. */}
            <BrandLink className="flex min-w-0 items-center gap-2" onClick={() => onMobileClose?.()}>
              <img
                src={isDark ? sirenLogoDark : sirenLogoLight}
                alt=""
                className="h-6 w-6 flex-shrink-0"
              />
              <span className="font-semibold text-foreground">Siren</span>
            </BrandLink>
            <Button
              variant="ghost"
              size="icon"
              onClick={() => setIsCollapsed(true)}
              aria-label={collapseLabel}
              className={cn(
                'ml-auto h-7 w-7 text-muted-foreground',
                // A drawer is opened and closed, not collapsed to icons.
                isDrawerCapable && 'hidden md:inline-flex'
              )}
            >
              <PanelLeftClose className="h-4 w-4" />
            </Button>
          </>
        )}
      </div>

      {/* Navigation */}
      <nav aria-label={translate('Main')} className="flex-1 overflow-y-auto pt-2 pb-2">
        {choosePlanUrl ? (
          <ul className="space-y-px px-2" data-testid="limited-nav">
            {[
              { to: '/settings/integrations', label: translate('Integrations'), icon: Plug, show: true },
              { to: '/properties', label: translate('Properties'), icon: Globe, show: showProperties === true },
              { to: '/settings/billing', label: translate('Billing & Usage'), icon: CreditCard, show: canManageBilling === true },
            ]
              .filter((item) => item.show)
              .map((item) => (
                <li key={item.to}>
                  <RailTooltip label={item.label} show={isCollapsed}>
                    <NavLink
                      to={item.to}
                      aria-label={isCollapsed ? item.label : undefined}
                      className={({ isActive }) =>
                        cn(
                          'flex items-center gap-2.5 rounded-md px-2.5 transition-colors',
                          isDrawer ? 'h-10 text-[15px]' : 'h-8 text-[13px]',
                          'hover:bg-accent hover:text-accent-foreground',
                          isActive ? 'bg-accent text-accent-foreground font-medium' : 'text-muted-foreground',
                          isCollapsed && 'justify-center px-0'
                        )
                      }
                    >
                      <item.icon className="h-4 w-4 flex-shrink-0" />
                      {!isCollapsed && <span>{item.label}</span>}
                    </NavLink>
                  </RailTooltip>
                </li>
              ))}
            <li>
              <RailTooltip label={translate('Choose a plan')} show={isCollapsed}>
                <a
                  href={choosePlanUrl}
                  target="_blank"
                  rel="noreferrer"
                  aria-label={isCollapsed ? translate('Choose a plan') : undefined}
                  className={cn(
                    'flex items-center gap-2.5 rounded-md px-2.5 text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground',
                    isDrawer ? 'h-10 text-[15px]' : 'h-8 text-[13px]',
                    isCollapsed && 'justify-center px-0'
                  )}
                >
                  <CreditCard className="h-4 w-4 flex-shrink-0" />
                  {!isCollapsed && <span>{translate('Choose a plan')}</span>}
                </a>
              </RailTooltip>
            </li>
          </ul>
        ) : (
          <GroupNav groups={groups} isCollapsed={isCollapsed} isDrawer={isDrawer} navBadges={navBadges} />
        )}
      </nav>

      {/* Bottom: the org and account menu, which holds settings and the theme */}
      <div className="border-t p-2 space-y-1">
        {footerContent}

        {hideAccount ? (
          <ThemeToggle isCollapsed={isCollapsed} isDark={isDark} setIsDark={setIsDark} />
        ) : (
          <OrgSwitcher
            isCollapsed={isCollapsed}
            currentOrgName={currentOrgName}
            currentOrgId={currentOrgId}
            userEmail={userEmail}
            memberships={memberships}
            orgBadges={orgBadges}
            onSwitchOrg={onSwitchOrg}
            onSignOut={onSignOut}
            canManageMembers={canManageMembers}
            canManageOrganization={canManageOrganization}
            showEmailPreferences={showEmailPreferences}
            canManageBilling={canManageBilling}
            canManageApiKeys={canManageApiKeys}
            canManageWebhooks={canManageWebhooks}
            showProperties={showProperties}
            showCurrencies={showCurrencies}
            navItemFilter={navItemFilter}
            canUseSiteTools={canUseSiteTools}
            choosePlanUrl={choosePlanUrl}
            isDark={isDark}
            setIsDark={setIsDark}
            forceOpen={accountMenuOpen}
            onStartTour={onStartTour}
            menuTop={accountMenuTop}
          />
        )}
      </div>
    </aside>
    </TooltipProvider>
  )
}
