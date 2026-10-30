/**
 * Code types as a person knows them.
 *
 * Cloud stores a coupon code under the integration and Property it belongs
 * to, such as `coupon@source:shopify@property:7` or
 * `coupon@source:wc@property:5`, and a connected site's older codes under
 * its Property alone, `coupon@property:5`. Compare codes by the plain type,
 * so every integration's coupon is still a coupon.
 */
const QUALIFIERS = /(@(property:\d+|source:[a-z0-9_-]+))+$/

/** The type with every `@source:name` and `@property:N` qualifier taken off. */
export function plainAliasType(type: string | null | undefined): string {
  return (type ?? '').replace(QUALIFIERS, '')
}

/** Whether a code is of a type, in any site's namespace. */
export function isAliasType(alias: { type?: string | null } | null | undefined, type: string): boolean {
  return plainAliasType(alias?.type) === type
}
