/**
 * What kind of place a Property is, as the server's PropertyKind names it.
 *
 * A website has an address, and collaborators share links to it. A storefront
 * is a shop people visit in person, with no website: there is no link to share
 * and no site to check, so collaborators share coupon codes instead.
 */
export type PropertyKind = 'site' | 'storefront'

/** Whether a Property is a storefront. A Property from an older server is a website. */
export function isStorefront(property: { kind?: string | null }): boolean {
  return property.kind === 'storefront'
}
