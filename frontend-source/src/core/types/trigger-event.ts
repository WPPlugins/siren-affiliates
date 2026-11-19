/**
 * An event a program can trigger on, as this setup sees it.
 *
 * Not to be mixed up with an ingest slug, what outside code sends, or a report's
 * activity type, which groups several of these together.
 */
export type TriggerEventStatus = 'available' | 'needs_integration' | 'needs_upgrade' | 'archived'

/** One of the org's own events, which its site sends to its address with an API key. Siren Cloud only. */
export interface TriggerEventCustom {
  /** The event type's record id, for renaming and archiving it. */
  eventTypeId: number
  slug: string
  /** Where the site sends it, such as `/event/1234312454132`. */
  address: string
  archived: boolean
}

export interface TriggerEventIntegration {
  id: string
  name: string
  /** Whether a store in this setup runs it. */
  active: boolean
  /** On Siren Cloud, the stores that run it. */
  stores: string[]
  /** Its card in Siren Cloud's Integrations directory. */
  directorySlug: string | null
}

export interface TriggerEventStore {
  id: number
  name: string
  supplied: boolean
}

export interface TriggerEvent {
  id: string
  name: string
  description: string
  status: TriggerEventStatus
  /** The lowest WordPress edition with this event. Null on Siren Cloud, where every plan has it. */
  plan: string | null
  /** The edition this setup would have to move to. */
  needsEdition: string | null
  /** What's missing without an integration, such as "a form plugin". */
  integrationNeed: string | null
  /** What sets off an available event with no integration behind it, such as the tracking script. */
  firesWith: string | null
  integrations: TriggerEventIntegration[]
  /** Which stores have it, only where an org's stores can differ. */
  stores: TriggerEventStore[]
  /** Null where this site can't read its programs. */
  programCount: number | null
  /** A plugin added this event, so Siren can say nothing else about it. */
  fromPlugin: boolean
  /** Set for one of the org's own events. Null or missing for every other event. */
  custom?: TriggerEventCustom | null
}

export interface TriggerEventRoute {
  key: string
  kind: 'ingest' | 'browser' | 'setup'
  editions: string[]
  availableHere: boolean
  label: string
  summary: string
  slug: string | null
  payload: Record<string, unknown> | null
}

export interface TriggerEventDetail extends TriggerEvent {
  howItHappens: string | null
  routes: TriggerEventRoute[]
  /** The bucket reports count it in. Several events can share one. */
  activityType: string | null
}

export interface TriggerEventList {
  edition: string
  events: TriggerEvent[]
}
