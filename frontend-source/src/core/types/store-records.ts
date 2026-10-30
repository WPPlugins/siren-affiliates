/**
 * Whether the screens for one kind of store record, such as coupons, show for
 * the current member. Both apps receive it from the server at boot: Siren
 * Cloud with GET /auth/me, WordPress with the admin bootstrap. It gates the
 * interface only. The API answers whatever is active.
 */
export interface RecordCapability {
  /** The kind, such as `coupon`. */
  kind: string
  /** The feature an integration declares to provide it, such as `coupons`. */
  feature: string
  /** An active integration on a reachable Property provides the kind. */
  available: boolean
  /** The kind's screens show: it's available, or records of it exist. */
  shown: boolean
  /** The member can reach records of the kind. */
  hasRecords: boolean
  /** The reachable Properties whose integrations provide the kind. */
  propertyIds: number[]
  /** The reachable Properties that hold records of the kind. */
  propertyIdsWithRecords: number[]
}

/** Every kind's capability, keyed by kind. */
export type RecordCapabilities = Record<string, RecordCapability>

/**
 * Keeps only well-formed entries from a server payload, so a malformed or
 * older answer reads as "nothing known" instead of breaking a screen.
 */
export function parseRecordCapabilities(value: unknown): RecordCapabilities {
  if (!value || typeof value !== 'object' || Array.isArray(value)) {
    return {}
  }

  const parsed: RecordCapabilities = {}
  for (const [kind, raw] of Object.entries(value as Record<string, unknown>)) {
    if (!raw || typeof raw !== 'object') {
      continue
    }
    const entry = raw as Record<string, unknown>
    const ids = (list: unknown): number[] =>
      Array.isArray(list) ? list.map(Number).filter((id) => Number.isInteger(id) && id >= 0) : []
    const available = entry.available === true
    const hasRecords = entry.hasRecords === true
    parsed[kind] = {
      kind,
      feature: typeof entry.feature === 'string' ? entry.feature : '',
      available,
      shown: entry.shown === true || available || hasRecords,
      hasRecords,
      propertyIds: ids(entry.propertyIds),
      propertyIdsWithRecords: ids(entry.propertyIdsWithRecords),
    }
  }

  return parsed
}

/**
 * Whether a kind's screens show. A kind the server didn't mention is hidden.
 */
export function isRecordKindShown(capabilities: RecordCapabilities | undefined, kind: string): boolean {
  return capabilities?.[kind]?.shown === true
}

/**
 * Whether a kind's screens should carry the "no active integration provides
 * this" banner: records exist, but nothing provides the kind any more.
 */
export function isRecordKindOrphaned(capabilities: RecordCapabilities | undefined, kind: string): boolean {
  const capability = capabilities?.[kind]
  return capability !== undefined && !capability.available && capability.hasRecords
}

/**
 * Whether a Property's own screens, such as its card, show for a kind: one of
 * its integrations provides it, or it holds records of the kind.
 */
export function isRecordKindShownForProperty(capabilities: RecordCapabilities | undefined, kind: string, propertyId: number): boolean {
  const capability = capabilities?.[kind]
  return capability !== undefined && (capability.propertyIds.includes(propertyId) || capability.propertyIdsWithRecords.includes(propertyId))
}
