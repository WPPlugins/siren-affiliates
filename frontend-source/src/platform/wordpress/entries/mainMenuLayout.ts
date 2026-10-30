/**
 * How the WordPress Siren screen lays itself out: where it opens, whether it
 * offers the tabs that read or write the store's own records, such as
 * Import, and whether it shows only the Siren Cloud tab. The one place that
 * decides it.
 *
 * - The Siren Cloud connector before it connects (`adminScope`
 *   `connect-only`) shows only the Siren Cloud tab, Connection settings, and
 *   opens on it.
 * - A store Siren Cloud manages opens on License or Utilities, without the
 *   local-record tabs.
 * - Any other connector store opens on the Siren Cloud tab, without them. The
 *   connector keeps no records of its own, so a recipe import started there
 *   would never run.
 * - An edition opens on License or Import, with them.
 */
export function mainMenuLayout({
  connector,
  adminScope,
  managedInCloud,
  licensedTier,
}: {
  /** True in the Siren Cloud connector's build. */
  connector: boolean
  /** How much of the admin the connector shows, as `window.sirenConfig.connectedSite.adminScope` says. */
  adminScope?: string
  managedInCloud: boolean
  licensedTier: boolean
}): { defaultRoute: string; localRecords: boolean; connectOnly: boolean } {
  if (connector && adminScope === 'connect-only') {
    return { defaultRoute: '/siren-cloud', localRecords: false, connectOnly: true }
  }

  if (managedInCloud) {
    return { defaultRoute: licensedTier ? '/license' : '/utilities', localRecords: false, connectOnly: false }
  }

  if (connector) {
    return { defaultRoute: '/siren-cloud', localRecords: false, connectOnly: false }
  }

  return { defaultRoute: licensedTier ? '/license' : '/import', localRecords: true, connectOnly: false }
}

/**
 * Whether Utilities shows the "Siren Cloud plan" block: only in the Siren
 * Cloud connector's build, and only once the store is connected. An edition
 * never shows it.
 */
export function showsCloudPlanBlock({ connector, connected }: { connector: boolean; connected: boolean }): boolean {
  return connector && connected
}
