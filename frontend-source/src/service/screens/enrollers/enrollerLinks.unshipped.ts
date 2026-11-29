import type { SidebarPage } from '@service/components/sidebar/groups'

/**
 * The free plugin's stand-in for a paid edition's menu pages and WordPress
 * admin pages (see lite-paid-sources.json). It adds none.
 */
export const ENROLLER_MENU_PAGES: SidebarPage[] = []

export const ENROLLER_WORDPRESS_PAGES: Record<string, string> = {}

/** A paid edition's record has no page here, so anything that names one shows its name alone. */
export function enrollerPagePath(_id: number): string | null {
  void _id
  return null
}
