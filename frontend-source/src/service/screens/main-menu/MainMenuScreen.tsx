import type { ReactNode } from 'react'
import { NavLink, Outlet } from 'react-router-dom'
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'

interface TabDef {
  to: string
  label: string
  /** When true, only render this tab on tiers that license (essentials). */
  licensedTiersOnly?: boolean
  /**
   * Server-side capability flag (injected via sirenConfig) that must be
   * true for the tab to render. Used for Utilities/Logs (UtilitiesAccess)
   * and Import/Export (RecipeAccess). Tabs without a `capability` always
   * render for the tier they apply to.
   */
  capability?: 'utilities' | 'recipeImport' | 'recipeExport'
  /**
   * Hidden in the connector once Siren Cloud manages the store, because the
   * tab reads or writes the store's own records.
   */
  localRecords?: boolean
}

const TABS: TabDef[] = [
  // Compile-time fold: on tiers without licensing the define is false and
  // this entry (label string included) is dropped from the bundle entirely.
  ...(import.meta.env.FEATURE_LICENSING
    ? [{ to: 'license', label: 'License', licensedTiersOnly: true }]
    : []),
  { to: 'import', label: 'Import', capability: 'recipeImport', localRecords: true },
  { to: 'export', label: 'Export', capability: 'recipeExport', localRecords: true },
  { to: 'utilities', label: 'Utilities', capability: 'utilities' },
  { to: 'logs', label: 'Logs', capability: 'utilities' },
  // An edition's call to action, or the connector's Connection settings.
  // Both are for the admins the utilities gate already picks.
  { to: 'siren-cloud', label: 'Siren Cloud', capability: 'utilities' },
]

/**
 * Top-level Siren admin screen. A tab bar over a routed outlet where each tab
 * is a child route rendered inside `<Outlet />`. Deep links like
 * `?route=/import/imports/abc` land on the right tab without a full reload.
 *
 * Tab visibility is both tier-gated and capability-gated. License shows
 * only on tiers that ship a license key (essentials / pro). Utilities, Logs,
 * Import, and Export are hidden for users whose server-side capability
 * check would 403 anyway, so the UI doesn't advertise surfaces the user
 * can't use. Capabilities are injected by `EnqueueReactAdminAssets::injectConfig()`.
 *
 * In the Siren Cloud connector, once Siren Cloud manages the store, the
 * screen is the troubleshooting stop of the doorway admin: Import and Export
 * leave, and the connector passes a banner that points to the Siren Cloud
 * dashboard.
 */
export function MainMenuScreen({
  notice,
  hideLocalRecordTabs = false,
  connectOnly = false,
}: {
  /** Shown above the tabs, such as the connector's managed-in-Cloud banner. */
  notice?: ReactNode
  /** Hides the tabs that read or write the store's own records. */
  hideLocalRecordTabs?: boolean
  /**
   * Set on the Siren Cloud connector before it connects. It keeps no Siren
   * records of its own, so the screen offers only the Siren Cloud tab, where
   * the merchant connects the store.
   */
  connectOnly?: boolean
} = {}) {
  const { translate } = useTranslation()

  const platform = usePlatform()
  const tier = platform?.tier
  const capabilities = platform?.capabilities ?? {}
  const isLicensedTier = tier === 'essentials' || tier === 'pro'

  const visibleTabs = TABS.filter((tab) => {
    if (import.meta.env.FEATURE_LICENSING && tab.licensedTiersOnly && !isLicensedTier) return false
    if (tab.capability && !capabilities[tab.capability]) return false
    if (hideLocalRecordTabs && tab.localRecords) return false
    if (connectOnly && tab.to !== 'siren-cloud') return false
    return true
  })

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-2xl font-semibold">{translate('Siren')}</h1>
      </header>

      {notice}

      <nav
        className="flex items-center gap-1 border-b overflow-x-auto siren-tabs"
        aria-label={translate('Siren main menu')}
      >
        {visibleTabs.map((tab) => (
          <NavLink
            key={tab.to}
            to={tab.to}
            end={tab.to === 'license'}
            className={({ isActive }) =>
              [
                'siren-tab',
                isActive ? 'siren-tab--active' : 'siren-tab--inactive',
              ].join(' ')
            }
          >
            {translate(tab.label)}
          </NavLink>
        ))}
      </nav>

      <Outlet />
    </div>
  )
}
