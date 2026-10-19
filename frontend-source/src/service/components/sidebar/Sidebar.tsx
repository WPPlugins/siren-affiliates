import { useState, useEffect, useRef } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import {
  ChevronLeft,
  ChevronRight,
  Users,
  UsersRound,
  Waypoints,
  FileText,
  Target,
  Activity,
  Wallet,
  CreditCard,
  UserPlus,
  Receipt,
  Layers,
  Moon,
  Sun,
  ChevronsUpDown,
  LogOut,
  Key,
  Webhook,
  Upload,
  Plug,
  Globe,
  Download,
  Wrench,
  ScrollText,
  Package,
} from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { supports } from '@core/constants/features'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import {
  Button,
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@service/components/ui'
import { SIDEBAR_ID } from './constants'
import sirenLogoDark from '@/assets/siren-logo.svg'
import sirenLogoLight from '@/assets/siren-logo-light-mode.svg'

/** Below this width the sidebar is a drawer. Matches Tailwind's md breakpoint. */
const NARROW_QUERY = '(max-width: 767px)'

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
 * An organization the current user belongs to, as shown in the org
 * switcher. Owned by the service layer — platform auth modules (SaaS)
 * import this shape rather than the sidebar depending on a platform.
 */
export interface OrgMembership {
  orgId: number
  orgName: string
  orgSlug: string
  role: string
}

interface NavItem {
  to: string
  label: string
  icon: React.ComponentType<{ className?: string }>
  enabled: boolean
}

interface NavCategory {
  label: string
  items: NavItem[]
}

export interface SidebarProps {
  currentOrgName?: string
  currentOrgSlug?: string
  userEmail?: string
  memberships?: OrgMembership[]
  onSwitchOrg?: (orgId: number) => void
  onSignOut?: () => void
  /** Optional badges to show next to nav items, keyed by route path */
  navBadges?: Record<string, string>
  /** Hide the account/org switcher section */
  hideAccount?: boolean
  /** Extra content rendered in the bottom section, above the theme toggle */
  footerContent?: React.ReactNode
  /**
   * Optional runtime gate applied on top of each item's build-time `enabled`
   * flag, keyed by route path. Lets a platform hide items the current session
   * isn't entitled to (SaaS entitlements) without the shared sidebar knowing
   * anything about entitlements. Absent → every built item shows.
   */
  navItemFilter?: (to: string) => boolean
  /**
   * Show the Connected sites link in the account menu. On by default, as the
   * demo app expects. Siren Cloud shows it to org admins only.
   */
  canManageConnectedSites?: boolean
  /** Show the org member-management link in the account menu (admins only). */
  canManageMembers?: boolean
  /** Show the usage-billing settings link in the account menu (SaaS admins only). */
  canManageBilling?: boolean
  /** Show the hosted affiliate application page settings in the account menu (SaaS admins only). */
  canManageApplications?: boolean
  /** Show the Product owners link in the account menu (SaaS admins on a plan with product ownership). */
  canManageProductOwners?: boolean
  /** Show the Export, Utilities and Logs links in the account menu (admins only). */
  canUseSiteTools?: boolean
  /**
   * Show the API keys link in the account menu. On by default, since most
   * platforms have no role that lacks it. The SaaS turns it off for anyone
   * who is not an org admin.
   */
  canManageApiKeys?: boolean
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
}

const navCategories: NavCategory[] = [
  {
    label: 'Create',
    items: [
      { to: '/programs', label: 'Programs', icon: FileText, enabled: supports.programs },
      { to: '/program-groups', label: 'Program Groups', icon: Layers, enabled: supports.programGroups },
      { to: '/distributors', label: 'Distributors', icon: Waypoints, enabled: supports.distributors },
    ],
  },
  {
    label: 'Manage',
    items: [
      { to: '/collaborators', label: 'Collaborators', icon: Users, enabled: supports.collaborators },
      { to: '/collaborator-groups', label: 'Collaborator Groups', icon: UsersRound, enabled: supports.collaboratorGroups },
      { to: '/transactions', label: 'Transactions', icon: CreditCard, enabled: supports.transactions },
    ],
  },
  {
    label: 'Track',
    items: [
      { to: '/conversions', label: 'Conversions', icon: Target, enabled: supports.conversions },
      { to: '/engagements', label: 'Engagements', icon: Activity, enabled: supports.engagements },
    ],
  },
  {
    label: 'Reward',
    items: [
      { to: '/obligations', label: 'Obligations', icon: Receipt, enabled: supports.obligations },
      { to: '/fulfillments', label: 'Fulfillments', icon: Wallet, enabled: supports.fulfillments },
    ],
  },
]

function useTheme() {
  const [isDark, setIsDark] = useState(() => {
    if (typeof window !== 'undefined') {
      const stored = localStorage.getItem('theme')
      if (stored) return stored === 'dark'
      return window.matchMedia('(prefers-color-scheme: dark)').matches
    }
    return false
  })

  useEffect(() => {
    const root = document.documentElement
    if (isDark) {
      root.classList.add('dark')
      localStorage.setItem('theme', 'dark')
    } else {
      root.classList.remove('dark')
      localStorage.setItem('theme', 'light')
    }
  }, [isDark])

  return { isDark, setIsDark }
}

function ThemeToggle({ isCollapsed, isDark, setIsDark }: { isCollapsed: boolean; isDark: boolean; setIsDark: (value: boolean) => void }) {
  const { translate } = useTranslation()
  return (
    <Button
      variant="ghost"
      size="sm"
      onClick={() => setIsDark(!isDark)}
      className={cn('w-full', isCollapsed ? 'justify-center' : 'justify-start')}
      title={isCollapsed ? (isDark ? translate('Light mode') : translate('Dark mode')) : undefined}
    >
      {isDark ? (
        <>
          <Sun className="h-4 w-4" />
          {!isCollapsed && <span className="ml-2">{translate('Light Mode')}</span>}
        </>
      ) : (
        <>
          <Moon className="h-4 w-4" />
          {!isCollapsed && <span className="ml-2">{translate('Dark Mode')}</span>}
        </>
      )}
    </Button>
  )
}

function OrgSwitcher({
  isCollapsed,
  currentOrgName,
  currentOrgSlug,
  userEmail,
  memberships,
  onSwitchOrg,
  onSignOut,
  canManageMembers,
  canManageBilling,
  canManageApiKeys = true,
  canManageConnectedSites = true,
  canManageApplications,
  canManageProductOwners,
  canUseSiteTools,
}: {
  isCollapsed: boolean
  currentOrgName?: string
  currentOrgSlug?: string
  userEmail?: string
  memberships?: OrgMembership[]
  onSwitchOrg?: (orgId: number) => void
  onSignOut?: () => void
  canManageMembers?: boolean
  canManageBilling?: boolean
  canManageApiKeys?: boolean
  canManageConnectedSites?: boolean
  canManageApplications?: boolean
  canManageProductOwners?: boolean
  canUseSiteTools?: boolean
}) {
  const navigate = useNavigate()
  const { translate } = useTranslation()
  const otherOrgs = (memberships ?? []).filter((m) => m.orgSlug !== currentOrgSlug)

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          variant="ghost"
          size="sm"
          className={cn('w-full', isCollapsed ? 'justify-center' : 'justify-between')}
          title={isCollapsed ? (currentOrgName ?? 'Account') : undefined}
        >
          <span className={cn('flex items-center gap-2 truncate', isCollapsed && 'justify-center')}>
            <span className="flex h-5 w-5 items-center justify-center rounded bg-primary/10 text-[10px] font-bold text-primary flex-shrink-0">
              {(currentOrgName ?? 'S')[0].toUpperCase()}
            </span>
            {!isCollapsed && (
              <span className="truncate text-sm">{currentOrgName ?? 'Account'}</span>
            )}
          </span>
          {!isCollapsed && <ChevronsUpDown className="h-3.5 w-3.5 flex-shrink-0 text-muted-foreground" />}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent side="top" align="start" className="w-56">
        <DropdownMenuLabel className="font-normal">
          <div className="flex flex-col space-y-1">
            <p className="text-sm font-medium leading-none">{currentOrgName ?? 'Siren'}</p>
            {userEmail && (
              <p className="text-xs leading-none text-muted-foreground">{userEmail}</p>
            )}
          </div>
        </DropdownMenuLabel>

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
                <span className="flex h-5 w-5 items-center justify-center rounded bg-muted text-[10px] font-bold flex-shrink-0">
                  {m.orgName[0].toUpperCase()}
                </span>
                <span className="ml-2 truncate">{m.orgName}</span>
              </DropdownMenuItem>
            ))}
          </>
        )}

        <DropdownMenuSeparator />
        <DropdownMenuLabel className="text-xs text-muted-foreground">
          {translate('Settings')}
        </DropdownMenuLabel>
        {canManageApiKeys && (
          <DropdownMenuItem onClick={() => navigate('/settings/api-keys')} className="cursor-pointer">
            <Key className="h-4 w-4" />
            <span className="ml-2">{translate('API Keys')}</span>
          </DropdownMenuItem>
        )}
        <DropdownMenuItem onClick={() => navigate('/settings/webhooks')} className="cursor-pointer">
          <Webhook className="h-4 w-4" />
          <span className="ml-2">{translate('Webhooks')}</span>
        </DropdownMenuItem>
        <DropdownMenuItem onClick={() => navigate('/settings/integrations')} className="cursor-pointer">
          <Plug className="h-4 w-4" />
          <span className="ml-2">{translate('Integrations')}</span>
        </DropdownMenuItem>
        {canManageConnectedSites && (
          <DropdownMenuItem onClick={() => navigate('/settings/connected-sites')} className="cursor-pointer">
            <Globe className="h-4 w-4" />
            <span className="ml-2">{translate('Connected sites')}</span>
          </DropdownMenuItem>
        )}
        {canManageMembers && (
          <DropdownMenuItem onClick={() => navigate('/settings/members')} className="cursor-pointer">
            <UsersRound className="h-4 w-4" />
            <span className="ml-2">{translate('Members')}</span>
          </DropdownMenuItem>
        )}
        {canManageBilling && (
          <DropdownMenuItem onClick={() => navigate('/settings/billing')} className="cursor-pointer">
            <CreditCard className="h-4 w-4" />
            <span className="ml-2">{translate('Billing & Usage')}</span>
          </DropdownMenuItem>
        )}
        {canManageApplications && (
          <DropdownMenuItem onClick={() => navigate('/settings/applications')} className="cursor-pointer">
            <UserPlus className="h-4 w-4" />
            <span className="ml-2">{translate('Affiliate applications')}</span>
          </DropdownMenuItem>
        )}
        {canManageProductOwners && (
          <DropdownMenuItem onClick={() => navigate('/settings/product-owners')} className="cursor-pointer">
            <Package className="h-4 w-4" />
            <span className="ml-2">{translate('Product owners')}</span>
          </DropdownMenuItem>
        )}
        {canUseSiteTools && (
          <>
            <DropdownMenuItem onClick={() => navigate('/settings/export')} className="cursor-pointer">
              <Download className="h-4 w-4" />
              <span className="ml-2">{translate('Export')}</span>
            </DropdownMenuItem>
            <DropdownMenuItem onClick={() => navigate('/settings/utilities')} className="cursor-pointer">
              <Wrench className="h-4 w-4" />
              <span className="ml-2">{translate('Utilities')}</span>
            </DropdownMenuItem>
            <DropdownMenuItem onClick={() => navigate('/settings/logs')} className="cursor-pointer">
              <ScrollText className="h-4 w-4" />
              <span className="ml-2">{translate('Logs')}</span>
            </DropdownMenuItem>
          </>
        )}
        <DropdownMenuItem onClick={() => navigate('/import')} className="cursor-pointer">
          <Upload className="h-4 w-4" />
          <span className="ml-2">{translate('Import recipe')}</span>
        </DropdownMenuItem>
        <DropdownMenuSeparator />
        <DropdownMenuItem onClick={() => onSignOut?.()} className="cursor-pointer text-destructive focus:text-destructive">
          <LogOut className="h-4 w-4" />
          <span className="ml-2">{translate('Sign out')}</span>
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  )
}

export function Sidebar({
  currentOrgName,
  currentOrgSlug,
  userEmail,
  memberships,
  onSwitchOrg,
  onSignOut,
  navBadges,
  hideAccount,
  footerContent,
  navItemFilter,
  canManageMembers,
  canManageBilling,
  canManageApiKeys,
  canManageConnectedSites,
  canManageApplications,
  canManageProductOwners,
  canUseSiteTools,
  mobileOpen = false,
  onMobileClose,
}: SidebarProps) {
  const [collapsedPreference, setIsCollapsed] = useState(false)
  const { isDark, setIsDark } = useTheme()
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

  return (
    <>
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
      {/* Logo */}
      <div className={cn(
        'h-14 flex items-center border-b px-4',
        isCollapsed ? 'justify-center' : 'gap-2'
      )}>
        <img
          src={isDark ? sirenLogoDark : sirenLogoLight}
          alt="Siren"
          className="h-6 w-6 flex-shrink-0"
        />
        {!isCollapsed && (
          <span className="font-semibold text-foreground">Siren</span>
        )}
      </div>

      {/* Navigation */}
      <nav className="flex-1 overflow-y-auto py-2">
        {navCategories.map((category) => {
          const enabledItems = category.items.filter(
            (item) => item.enabled && (navItemFilter ? navItemFilter(item.to) : true)
          )
          if (enabledItems.length === 0) return null

          return (
            <div key={category.label} className="mb-2">
              {!isCollapsed && (
                <div className="px-4 py-1.5">
                  <span className="text-[10px] font-normal text-muted-foreground uppercase tracking-widest">
                    {category.label}
                  </span>
                </div>
              )}
              <ul className="space-y-1 px-2">
                {enabledItems.map((item) => (
                  <li key={item.to}>
                    <NavLink
                      to={item.to}
                      end={item.to === '/'}
                      className={({ isActive }) =>
                        cn(
                          'flex items-center gap-3 px-3 py-2 rounded-md text-sm transition-colors',
                          'hover:bg-accent hover:text-accent-foreground',
                          isActive
                            ? 'bg-accent text-accent-foreground font-medium'
                            : 'text-muted-foreground',
                          isCollapsed && 'justify-center'
                        )
                      }
                      title={isCollapsed ? item.label : undefined}
                    >
                      <item.icon className="h-4 w-4 flex-shrink-0" />
                      {!isCollapsed && <span>{item.label}</span>}
                      {!isCollapsed && navBadges?.[item.to] && (
                        <span className="ml-auto flex items-center gap-1 text-[10px] text-amber-700 dark:text-amber-400 font-medium">
                          <svg className="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                            <path strokeLinecap="round" strokeLinejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z" />
                          </svg>
                          {navBadges[item.to]}
                        </span>
                      )}
                    </NavLink>
                  </li>
                ))}
              </ul>
            </div>
          )
        })}
      </nav>

      {/* Bottom Section */}
      <div className="border-t p-2 space-y-1">
        {/* Org Switcher */}
        {!hideAccount && (
          <OrgSwitcher
            isCollapsed={isCollapsed}
            currentOrgName={currentOrgName}
            currentOrgSlug={currentOrgSlug}
            userEmail={userEmail}
            memberships={memberships}
            onSwitchOrg={onSwitchOrg}
            onSignOut={onSignOut}
            canManageMembers={canManageMembers}
            canManageBilling={canManageBilling}
            canManageApiKeys={canManageApiKeys}
            canManageConnectedSites={canManageConnectedSites}
            canManageApplications={canManageApplications}
            canManageProductOwners={canManageProductOwners}
            canUseSiteTools={canUseSiteTools}
          />
        )}

        {/* Extra content */}
        {footerContent}

        {/* Theme Toggle */}
        <ThemeToggle isCollapsed={isCollapsed} isDark={isDark} setIsDark={setIsDark} />

        {/* Collapse Toggle */}
        <Button
          variant="ghost"
          size="sm"
          onClick={() => setIsCollapsed(!isCollapsed)}
          className={cn(
            'w-full',
            isCollapsed ? 'justify-center' : 'justify-start',
            // A drawer is opened and closed, not collapsed to icons.
            isDrawerCapable && 'hidden md:inline-flex'
          )}
          title={isCollapsed ? translate('Expand') : undefined}
        >
          {isCollapsed ? (
            <ChevronRight className="h-4 w-4" />
          ) : (
            <>
              <ChevronLeft className="h-4 w-4" />
              <span className="ml-2">{translate('Collapse')}</span>
            </>
          )}
        </Button>
      </div>
    </aside>
    </>
  )
}
