/**
 * Fulfillment status values.
 */
export type FulfillmentStatus = 'pending' | 'processing' | 'complete' | 'failed'

/**
 * A fulfillment represents a payout batch.
 * Groups payouts for disbursement processing.
 */
export interface Fulfillment {
  id: number
  status: FulfillmentStatus
  dateCreated: string
  dateModified?: string
  dateCompleted?: string

  // Extended fields - computed/joined
  payoutCount?: number
  paidCount?: number
  /** Every payout that is not paid, so the failed ones are counted here too. */
  unpaidCount?: number
  /** Payouts the payout provider refused. These need an admin's attention. */
  failedCount?: number
  /** Payouts waiting on their collaborator's payout setup. They are unpaid too. */
  waitingCount?: number
  totalValue?: number
  currency?: string

  // Nested payouts for detail view
  payouts?: Payout[]
}

/**
 * One fulfillment as POST /fulfillments/generate returns it: the saved record
 * and nothing computed. The currency, the obligation count and the total are
 * not part of this response. Read them from the fulfillment itself.
 */
export interface GeneratedFulfillment {
  id: number
  status: FulfillmentStatus
  dateCreated: string | null
  dateModified: string | null
}

/**
 * The body of POST /fulfillments/generate. One fulfillment per currency among
 * the obligations that were paid, and none when no obligation was eligible.
 */
export interface GenerateFulfillmentsResponse {
  success: boolean
  fulfillments: GeneratedFulfillment[]
  /**
   * The approved rewards the run left for people on their way in, one entry
   * for each person and currency. They stay approved and are paid by the
   * first run after the person is active. It also names each person turned
   * away before they were ever active who holds an approved reward, which
   * won't be paid. Each entry's message says which.
   */
  notPaid?: NotPaidUntilActive[]
}

/**
 * What a payout run left for one person on their way in, whose email isn't
 * confirmed, who waits for review or who was invited, in one currency.
 */
export interface NotPaidUntilActive {
  collaboratorId: number
  collaboratorName: string
  currency: string
  value: number
  obligationIds: number[]
  /** What a manager reads, such as "Mira Holt isn't active yet, so this wasn't paid. It will be once they're active." */
  message: string
}

/** What `POST /payouts/waiting-preview` answers. */
export interface WaitingPayoutsPreviewResult {
  count: number
  waiting: WaitingPayoutPreview[]
  /** The people a fulfillment made now would leave unpaid until they are active. */
  notActive?: NotPaidUntilActive[]
  /** The people turned away before they were ever active, whose approved rewards a fulfillment won't pay. */
  turnedAway?: NotPaidUntilActive[]
}

/**
 * Input for updating a fulfillment.
 */
export interface FulfillmentInput {
  status?: FulfillmentStatus
}

/**
 * A payout a fulfillment would leave waiting on its collaborator, because
 * its currency is paid out automatically through a method they have not set
 * up. What `POST /payouts/waiting-preview` answers, one per payout.
 */
export interface WaitingPayoutPreview {
  collaboratorId: number
  collaboratorName?: string | null
  currency: string
  value: number
  /** The payout method to set up, by id, such as 'stripe' or 'paypal'. */
  method: string
}

/**
 * Payout status values.
 * A manual payout is either paid or unpaid. An automatic payout also passes
 * through 'processing' and ends 'failed' when the payout provider refuses it.
 */
export type PayoutStatus = 'paid' | 'unpaid' | 'processing' | 'failed'

/**
 * A payout represents a single payment to a collaborator.
 * Linked to a fulfillment batch for processing.
 *
 * Note: Backend Payout model has: id, collaboratorId, fulfillmentId, status, value, currency, datePaid, dateCreated, dateModified, failureReason, dateFailed, waitingReason, dateWaiting
 */
export interface Payout {
  id: number
  collaboratorId: number
  fulfillmentId?: number
  status: PayoutStatus
  value: number
  currency: string
  datePaid?: string
  dateCreated: string
  dateModified?: string
  /**
   * Why the last automatic attempt failed, in the payout provider's words.
   * Set only while the payout is 'failed', and only for an admin session.
   */
  failureReason?: string | null
  /** When the last automatic attempt failed. */
  dateFailed?: string | null
  /**
   * Why an unpaid payout waits on its collaborator, such as
   * 'stripe_account_missing'. A waiting payout is still 'unpaid', and is sent
   * on its own once the collaborator sets up the payout method it goes
   * through. Null when the payout does not wait on them.
   */
  waitingReason?: string | null
  /** When the collaborator's wait began. */
  dateWaiting?: string | null

  // Extended fields - joined from related tables
  collaboratorName?: string
  obligationCount?: number
}

/**
 * Why POST /payouts/autofulfill left a payout as it was.
 *
 * - noAutofulfiller: the currency has no automatic payout method.
 * - notInPlan: the currency's payout method is not part of the plan.
 * - alreadyPaid: the payout is already paid.
 * - processing: the payout is being sent right now.
 * - collaboratorGone: the collaborator is in the trash or was deleted.
 * - waitingOnCollaborator: the payout waits on the collaborator's payout
 *   setup, and they still have not set up the method. Siren sends it on its
 *   own once they do.
 * - collaboratorNotYetActive: the collaborator is on their way in and isn't
 *   active yet. Siren sends the payout on its own once they are.
 * - collaboratorNeverActive: the collaborator was turned away before they
 *   were ever active, so Siren doesn't send it.
 * - dispatchFailed: the attempt could not be queued. Sending again may work.
 */
export type AutofulfillSkipReason =
  | 'noAutofulfiller'
  | 'notInPlan'
  | 'alreadyPaid'
  | 'processing'
  | 'collaboratorGone'
  | 'waitingOnCollaborator'
  | 'collaboratorNotYetActive'
  | 'collaboratorNeverActive'
  | 'dispatchFailed'

/** One payout POST /payouts/autofulfill did not send. */
export interface AutofulfillSkippedPayout {
  id: number
  fulfillmentId: number
  currency: string
  reason: AutofulfillSkipReason
}

/**
 * What POST /payouts/autofulfill answers with. The payouts it counts as
 * dispatched were queued, and change to paid or failed once they run.
 */
export interface AutofulfillResult {
  dispatched: number
  dispatchedIds: number[]
  skipped: AutofulfillSkippedPayout[]
  skippedCounts: Partial<Record<AutofulfillSkipReason, number>>
}
