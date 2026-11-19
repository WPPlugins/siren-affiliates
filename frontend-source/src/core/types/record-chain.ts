/**
 * The chain behind a record: the opportunity, the engagements that competed
 * for it, and what each one led to. Read from `GET /notes/chain`.
 */

/** The record types a chain can start from. */
export const RECORD_CHAIN_TYPES = ['engagement', 'conversion', 'obligation', 'transaction'] as const

export type RecordChainType = (typeof RECORD_CHAIN_TYPES)[number]

/**
 * `won` won a reward that still stands, `reversed` won one that no longer
 * stands, `open` may still win, and `lost` was not credited. The name
 * `reversed` is only the state's key. Its `ending` says what happened, and
 * only `reversed` and `reversed_by_order` mean the win was approved first.
 */
export type RecordChainPathState = 'won' | 'reversed' | 'open' | 'lost'

/** `won` has a winning path, `reversed` had every win end, `open` is still waiting, `none` means no engagement won. */
export type RecordChainOutcome = 'won' | 'reversed' | 'open' | 'none'

/** How the platform ended an order, when it said. */
export type RecordChainOrderEnd = 'refund' | 'cancelled' | 'voided'

/**
 * How a win that no longer stands ended.
 *
 * - `rejected`: turned down, with nothing on record that it was approved.
 * - `reversed`: approved first, then rejected.
 * - `order_ended`: cancelled before approval, because the order ended.
 * - `reversed_by_order`: approved first, then reversed because the order ended.
 * - `partly_refunded`: the reward was cancelled because a refund of part of the order brought it to nothing.
 * - `deleted`: the reward was deleted or moved to the trash.
 */
export type RecordChainEnding = 'rejected' | 'reversed' | 'order_ended' | 'reversed_by_order' | 'partly_refunded' | 'deleted'

/**
 * Why an engagement earned nothing on a sale it has no conversion on, worked
 * out from what the records say now. No note stands behind it.
 *
 * - `engagement_used`: its conversion on an earlier sale has a reward that stands.
 * - `engagement_used_reward_ended`: it had a reward, which no longer stands.
 * - `engagement_used_no_reward`: its conversion came to no reward.
 * - `engagement_used_later`: its only conversions are on later sales.
 * - `engagement_ended`: the engagement is no longer active.
 * - `not_awarded`: the engagement is active, and has no conversion on this sale.
 */
export type RecordChainNotCredited =
  | 'engagement_used'
  | 'engagement_used_reward_ended'
  | 'engagement_used_no_reward'
  | 'engagement_used_later'
  | 'engagement_ended'
  | 'not_awarded'

/** The newest near-miss note on a path, in the words the activity feed uses. */
export interface RecordChainReason {
  noteId: number
  key: string
  text: string
  dateCreated: string | null
  /** The records whose activity shows this note, so another screen can link to it there. */
  records?: Array<{ type: RecordChainNoteRecordType; id: number }>
}

export type RecordChainNoteRecordType = 'conversion' | 'transaction' | 'obligation' | 'engagement' | 'payout'

export interface RecordChainEngagement {
  id: number
  status: string
  dateCreated: string | null
  dateModified: string | null
  /** A null name means the collaborator was deleted. */
  collaborator: { id: number; name: string | null }
  /** A null name means the program was deleted. Absent in a collaborator's portal, which never names a program (A164). */
  program?: { id: number; name: string | null }
  /** The coupon code held by this collaborator that was used on the opportunity. */
  couponCode?: string | null
  /** The sale that use of the code names. Null when it names none. */
  couponCodeSale?: number | null
  /** The distributor the collaborator works through, when there's only one. */
  via?: { id: number; name: string } | null
}

export interface RecordChainConversion {
  id: number
  type: string
  status: string
  dateCreated: string | null
  transactionId: number | null
  obligationId: number | null
  /** Won a reward that still stands. */
  won: boolean
  /** Won a reward that no longer stands. */
  reversed: boolean
  /** How that reward ended, or null when it stands or never won. */
  ending: RecordChainEnding | null
  /** How its sale's order ended, when the platform said. */
  orderEnd?: RecordChainOrderEnd | null
  wonNothing: boolean
  /** Who made the newest decision on it: a member, Siren on its own, or the organization (a collaborator's own view, which never names a member). A member's name is null when their record is gone. */
  decidedBy?: { kind: 'member' | 'system' | 'organization'; name: string | null } | null
  /** Why this conversion stopped, or the note that a refund came after its payout. */
  reason?: RecordChainReason | null
  /** What a member wrote when rejecting it. */
  manualReason?: RecordChainReason | null
}

export interface RecordChainObligation {
  id: number
  status: string
  conversionId: number
  dateCreated: string | null
  value?: number
  currency?: string
  /** The payout it went into. */
  payoutId?: number | null
}

export interface RecordChainPayout {
  id: number
  /** The payout's screen is its fulfillment's. */
  fulfillmentId: number
  status: string
  value: number
  currency: string
  failureReason: string | null
  /** The activity note about the failure, which holds it in full. */
  failureNote?: RecordChainReason | null
  /** Why it waits on its collaborator. */
  waitingReason: string | null
  datePaid: string | null
}

export interface RecordChainRefund {
  id: number
  value: number
  currency: string
  dateRefunded: string | null
  /** What the platform did to the order, when it said. */
  kind?: RecordChainOrderEnd | null
}

export interface RecordChainTransaction {
  id: number
  status: string
  isTest: boolean
  dateCreated: string | null
  opportunityId: number | null
  /** The sale this one renews. */
  renewalOf?: number | null
  /** The first thing bought, with its quantity. */
  name?: string | null
  /** How many other things were bought. */
  moreLines?: number
  amount?: number | null
  currency?: string | null
  /** Whether it was refunded in `part` or as a `whole`. */
  refunded?: 'part' | 'whole' | null
  /** How the order ended, from its newest refund, when the platform said. */
  orderEnd?: RecordChainOrderEnd | null
  refunds?: RecordChainRefund[]
  /** Why no conversion came from it, and the engagements that rests on. Only on a chart about no sale in particular. */
  notCredited?: { reason: RecordChainNotCredited; engagementIds: number[] } | null
}

export interface RecordChainPath {
  engagement: RecordChainEngagement
  state: RecordChainPathState
  /** How the path's win ended, set only in the `reversed` state. */
  ending: RecordChainEnding | null
  conversions: RecordChainConversion[]
  obligations: RecordChainObligation[]
  /**
   * A losing path has the near-miss note, a reversed one the refund or
   * rejection note, and a won one the note that a refund came after its
   * reward was in a sent payout.
   */
  reason: RecordChainReason | null
  /** Why it earned nothing on the sale the screen is about, when it has no conversion on it. */
  notCredited?: RecordChainNotCredited | null
}

export interface RecordChainOpportunity {
  id: number
  status: string
  dateCreated: string | null
  lastTriggered: string | null
}

export interface RecordChain {
  opportunity: RecordChainOpportunity
  outcome: RecordChainOutcome
  /** How the wins ended when every one did, or `mixed` when they ended in different ways. */
  ending: RecordChainEnding | 'mixed' | null
  winningEngagementIds: number[]
  reversedEngagementIds: number[]
  /** How many engagements the opportunity has, which can be more than `paths` shows. */
  engagementTotal: number
  /** True when `paths` leaves engagements out. */
  capped: boolean
  /** How many engagements that made a sale the cap left out. */
  salesLeftOut: number
  /** False when the caller may not read obligations, so the chart says nothing about rewards. */
  rewardsShown: boolean
  paths: RecordChainPath[]
  transactions: RecordChainTransaction[]
  payouts?: RecordChainPayout[]
  /** Near misses on the opportunity that no path carries. */
  otherReasons: RecordChainReason[]
}

/**
 * Why a sale with no path came to nothing, worked out when it's read.
 *
 * - `no_engagement`: its opportunity has no engagement.
 * - `no_engagement_before_sale`: every engagement came after the sale.
 * - `no_opportunity`: no opportunity is on record for it.
 * - `unknown_tracking_id`: it names an opportunity Siren doesn't have.
 * - `engagements_unreadable`: it has conversions, but not their engagements.
 * - `unknown`: engagements were left out, so nothing can be said of them.
 */
export type RecordChainEmptyReason = 'no_engagement' | 'no_engagement_before_sale' | 'no_opportunity' | 'unknown_tracking_id' | 'engagements_unreadable' | 'unknown'

/** A sale that no chain draws a path for: the sale, its opportunity when it has one, and why. */
export interface RecordChainEmptySale {
  reason: RecordChainEmptyReason
  transaction: RecordChainTransaction
  opportunity: RecordChainOpportunity | null
}

export interface RecordChainResponse {
  record: { type: RecordChainType; id: number }
  /** The sale the screen is about, or null when it is about an engagement or a lead. */
  scopeTransactionId: number | null
  /** Set when the obligation on the screen was replaced after a partial refund. */
  replacedObligation?: { id: number; replacedBy: number } | null
  /** True when the record has more opportunities than `chains` shows. */
  capped: boolean
  caps: { engagements: number; transactions: number; conversions: number; opportunities: number }
  chains?: RecordChain[]
  /** Set on a sale's screen when no chain draws a path for it. */
  emptySale?: RecordChainEmptySale | null
}
