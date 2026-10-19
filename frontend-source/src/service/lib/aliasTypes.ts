/**
 * Code types as a person knows them.
 *
 * Cloud stores a code a connected site created, or brought along when it
 * moved, under its type qualified with the site's Property, such as
 * `coupon@property:5`. Compare codes by the plain type, so a site's coupon is
 * still a coupon.
 */
const PROPERTY_QUALIFIER = /@property:\d+$/

/** The type with any `@property:N` qualifier taken off. */
export function plainAliasType(type: string | null | undefined): string {
  return (type ?? '').replace(PROPERTY_QUALIFIER, '')
}

/** Whether a code is of a type, in any site's namespace. */
export function isAliasType(alias: { type?: string | null } | null | undefined, type: string): boolean {
  return plainAliasType(alias?.type) === type
}
