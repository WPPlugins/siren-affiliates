import { create } from 'zustand'
import { toast } from 'sonner'
import type { Collaborator } from '@core/types/collaborator'
import type { Engagement } from '@core/types/engagement'
import type { Payout } from '@core/types/fulfillment'
import type { Obligation } from '@core/types/obligation'
import type {
  CollaboratorCoupon,
  CollaboratorProfileInput,
  ReferralConfig,
} from '@core/types/collaborator-dashboard'
import { collaboratorDashboardApi, type ListParams } from '@service/api/collaborator-dashboard'
import { reportingApi } from '@service/api/reporting'
import {
  type ChartDataPoint,
  type ActivityCounts,
  toDateRange,
  toChartData,
  toActivityCounts,
  extractPercentile,
} from '@service/utils/reporting-helpers'
import { summarizeMoney, type MoneySummary } from '@service/utils/collaborator-money'
import { previousMonthOf } from '@service/utils/month-comparison'

interface CollaboratorDashboardState {
  // Configuration (from sirenConfig)
  collaboratorId: number | null
  referralConfig: ReferralConfig | null

  // Profile data
  profile: Collaborator | null
  isLoadingProfile: boolean
  isUpdatingProfile: boolean

  // Every reward (obligation) of the collaborator. The whole list, not a page: the
  // money totals and the commissions table are both built from it.
  rewards: Obligation[]
  isLoadingRewards: boolean

  // Engagements list
  engagements: Engagement[]
  engagementsTotal: number
  engagementsPage: number
  engagementsPerPage: number
  engagementsTotalPages: number
  isLoadingEngagements: boolean

  // Coupons list
  coupons: CollaboratorCoupon[]
  isLoadingCoupons: boolean

  // Every payout of the collaborator
  payouts: Payout[]
  isLoadingPayouts: boolean

  // Money totals by currency, added up from rewards and payouts
  balanceSummary: MoneySummary[]
  // True when the collaborator has more rows than the portal reads, so totals are partial
  moneyTruncated: boolean
  // True when a complete reward sits in a payout that was not loaded, so it is in no total and the totals may be low
  payoutsUnloaded: boolean

  // Reporting data
  activityChartData: ChartDataPoint[]
  activityCounts: ActivityCounts | null
  /** The month activityCounts is compared with, such as '2026-10'. */
  activityPreviousMonth: string
  standingPercentile: number | null
  isLoadingReporting: boolean

  // Error state
  error: string | null

  // Actions
  initialize: (collaboratorId: number, referralConfig: ReferralConfig) => void
  fetchProfile: () => Promise<void>
  updateProfile: (input: CollaboratorProfileInput) => Promise<Collaborator>
  fetchEngagements: (params?: ListParams) => Promise<void>
  fetchCoupons: () => Promise<void>
  clearError: () => void

  // Reporting actions
  fetchDashboardSummary: () => Promise<void>
  fetchActivityData: (timeRange: string) => Promise<void>
  fetchStandingData: () => Promise<void>
}

export const useCollaboratorDashboardStore = create<CollaboratorDashboardState>((set, get) => ({
  // Initial state
  collaboratorId: null,
  referralConfig: null,

  profile: null,
  isLoadingProfile: false,
  isUpdatingProfile: false,


  rewards: [],
  isLoadingRewards: false,

  engagements: [],
  engagementsTotal: 0,
  engagementsPage: 1,
  engagementsPerPage: 10,
  engagementsTotalPages: 0,
  isLoadingEngagements: false,

  coupons: [],
  isLoadingCoupons: false,

  payouts: [],
  isLoadingPayouts: false,

  balanceSummary: [],
  moneyTruncated: false,
  payoutsUnloaded: false,

  // Reporting initial state
  activityChartData: [],
  activityCounts: null,
  activityPreviousMonth: previousMonthOf(new Date()),
  standingPercentile: null,
  isLoadingReporting: false,

  error: null,

  initialize: (collaboratorId, referralConfig) => {
    set({ collaboratorId, referralConfig })
  },

  fetchProfile: async () => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingProfile: true, error: null })
    try {
      const profile = await collaboratorDashboardApi.getProfile(collaboratorId)
      set({ profile, isLoadingProfile: false })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch profile'
      set({ error: message, isLoadingProfile: false })
    }
  },

  updateProfile: async (input) => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      throw new Error('Collaborator ID not set')
    }

    set({ isUpdatingProfile: true, error: null })
    try {
      const updated = await collaboratorDashboardApi.updateProfile(collaboratorId, input)
      // The PUT response is partial — it omits fields the edit form never sends
      // back (referralCode, dateCreated). Hydrating straight from it would blank
      // the referral code in state, and a second save would then submit an empty
      // one (data loss). Re-fetch the authoritative full profile instead.
      await get().fetchProfile()
      set({ isUpdatingProfile: false })
      toast.success('Profile updated successfully')
      return get().profile ?? updated
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update profile'
      set({ error: message, isUpdatingProfile: false })
      toast.error(message)
      throw err
    }
  },

  fetchEngagements: async (params) => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingEngagements: true, error: null })
    try {
      const response = await collaboratorDashboardApi.getEngagements(collaboratorId, params)
      set({
        engagements: response.items,
        engagementsTotal: response.total,
        engagementsPage: response.page,
        engagementsPerPage: response.perPage,
        engagementsTotalPages: response.totalPages,
        isLoadingEngagements: false,
      })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch engagements'
      set({ error: message, isLoadingEngagements: false })
    }
  },

  fetchCoupons: async () => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingCoupons: true, error: null })
    try {
      const coupons = await collaboratorDashboardApi.getCoupons(collaboratorId)
      set({ coupons, isLoadingCoupons: false })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch coupons'
      set({ error: message, isLoadingCoupons: false })
    }
  },

  clearError: () => set({ error: null }),

  // === Reporting Actions ===

  /**
   * Loads everything the money figures are built from: every reward and every payout
   * of the collaborator. The totals are added up here, from those rows, through the
   * status mapping in collaborator-money. The dashboard cards, the earnings cards, the
   * chart and the commissions table all read this one result, so they cannot disagree.
   */
  fetchDashboardSummary: async () => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingReporting: true, isLoadingRewards: true, isLoadingPayouts: true, error: null })
    try {
      const [rewards, payouts] = await Promise.all([
        collaboratorDashboardApi.getAllRewards(collaboratorId),
        collaboratorDashboardApi.getAllPayouts(collaboratorId),
      ])

      const money = summarizeMoney(rewards.items, payouts.items)

      set({
        rewards: rewards.items,
        payouts: payouts.items,
        balanceSummary: money.summaries,
        moneyTruncated: rewards.truncated || payouts.truncated,
        payoutsUnloaded: money.unloadedPayoutCount > 0,
        isLoadingReporting: false,
        isLoadingRewards: false,
        isLoadingPayouts: false,
      })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch dashboard summary'
      set({ error: message, isLoadingReporting: false, isLoadingRewards: false, isLoadingPayouts: false })
    }
  },

  fetchActivityData: async (timeRange: string) => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingReporting: true, error: null })
    try {
      // Determine time dimension based on range
      const timeDimension = timeRange === 'this-month' || timeRange === 'last-month'
        ? 'time:day'
        : 'time:month'

      // Fetch chart data and comparison counts in parallel
      const [chartResponse, countsResponse] = await Promise.all([
        reportingApi.query({
          entity: 'engagements',
          metrics: ['count'],
          dimensions: ['type', timeDimension],
          date_range: toDateRange(timeRange),
          filters: [['is', 'collaboratorId', [collaboratorId]]],
          order_by: [[timeDimension, 'asc']],
        }),
        reportingApi.query({
          entity: 'engagements',
          metrics: ['count'],
          dimensions: ['type'],
          date_range: { current: 'month', previous: 'previous:month-so-far' },
          filters: [['is', 'collaboratorId', [collaboratorId]]],
        }),
      ])

      const activityChartData = toChartData(chartResponse, { pivotOn: 'type' })
      const activityCounts = toActivityCounts(countsResponse)

      // The server's month, so the wording cannot disagree with the window it read.
      const currentStart = new Date(`${countsResponse.meta.date_range?.start}T00:00:00Z`)
      const activityPreviousMonth = previousMonthOf(Number.isNaN(currentStart.getTime()) ? new Date() : currentStart)

      set({ activityChartData, activityCounts, activityPreviousMonth, isLoadingReporting: false })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch activity data'
      set({ error: message, isLoadingReporting: false })
    }
  },

  fetchStandingData: async () => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    try {
      const response = await reportingApi.query({
        entity: 'obligations',
        metrics: ['percentile:earnings'],
        date_range: 'month',
        filters: [['is', 'collaboratorId', [collaboratorId]]],
      })

      // No row means no standing has been worked out for this collaborator. Reading
      // that as percentile 0 told every collaborator they were in the "Top 100%".
      // The store ranks each currency on its own and sends one row per currency, with
      // no currency on it. With two rows, either one would be a guess at which
      // currency "Top %" means, so none is shown.
      const standingPercentile = response.results.length === 1 ? extractPercentile(response) : null
      set({ standingPercentile })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch standing data'
      set({ error: message })
    }
  },
}))
