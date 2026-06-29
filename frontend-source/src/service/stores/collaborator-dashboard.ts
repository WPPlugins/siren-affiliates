import { create } from 'zustand'
import { toast } from 'sonner'
import type { Collaborator } from '@core/types/collaborator'
import type { Engagement } from '@core/types/engagement'
import type { Payout } from '@core/types/fulfillment'
import type { Obligation } from '@core/types/obligation'
import type {
  CollaboratorStats,
  CollaboratorCoupon,
  CollaboratorProfileInput,
  ReferralConfig,
} from '@core/types/collaborator-dashboard'
import { collaboratorDashboardApi, type ListParams } from '@service/api/collaborator-dashboard'
import { fulfillmentsApi } from '@service/api/fulfillments'
import { reportingApi } from '@service/api/reporting'
import {
  type CurrencyBalance,
  type ChartDataPoint,
  type ActivityCounts,
  toDateRange,
  toChartData,
  toActivityCounts,
  extractPercentile,
  combineBalanceData,
} from '@service/utils/reporting-helpers'

interface CollaboratorDashboardState {
  // Configuration (from sirenConfig)
  collaboratorId: number | null
  referralConfig: ReferralConfig | null

  // Profile data
  profile: Collaborator | null
  isLoadingProfile: boolean
  isUpdatingProfile: boolean

  // Stats data
  stats: CollaboratorStats | null
  isLoadingStats: boolean

  // Rewards (obligations) list
  rewards: Obligation[]
  rewardsTotal: number
  rewardsPage: number
  rewardsPerPage: number
  rewardsTotalPages: number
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

  // Payouts list
  payouts: Payout[]
  payoutsTotal: number
  payoutsPage: number
  payoutsPerPage: number
  payoutsTotalPages: number
  isLoadingPayouts: boolean

  // Reporting data
  balanceSummary: CurrencyBalance[]
  earningsChartData: ChartDataPoint[]
  activityChartData: ChartDataPoint[]
  activityCounts: ActivityCounts | null
  standingPercentile: number | null
  isLoadingReporting: boolean

  // Error state
  error: string | null

  // Actions
  initialize: (collaboratorId: number, referralConfig: ReferralConfig) => void
  fetchProfile: () => Promise<void>
  updateProfile: (input: CollaboratorProfileInput) => Promise<Collaborator>
  fetchStats: () => Promise<void>
  fetchRewards: (params?: ListParams) => Promise<void>
  fetchEngagements: (params?: ListParams) => Promise<void>
  fetchCoupons: () => Promise<void>
  fetchPayouts: (params?: ListParams) => Promise<void>
  clearError: () => void

  // Reporting actions
  fetchDashboardSummary: () => Promise<void>
  fetchEarningsData: (timeRange: string) => Promise<void>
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

  stats: null,
  isLoadingStats: false,

  rewards: [],
  rewardsTotal: 0,
  rewardsPage: 1,
  rewardsPerPage: 10,
  rewardsTotalPages: 0,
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
  payoutsTotal: 0,
  payoutsPage: 1,
  payoutsPerPage: 10,
  payoutsTotalPages: 0,
  isLoadingPayouts: false,

  // Reporting initial state
  balanceSummary: [],
  earningsChartData: [],
  activityChartData: [],
  activityCounts: null,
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
      const profile = await collaboratorDashboardApi.updateProfile(collaboratorId, input)
      set({ profile, isUpdatingProfile: false })
      toast.success('Profile updated successfully')
      return profile
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update profile'
      set({ error: message, isUpdatingProfile: false })
      toast.error(message)
      throw err
    }
  },

  fetchStats: async () => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingStats: true, error: null })
    try {
      const stats = await collaboratorDashboardApi.getStats(collaboratorId)
      set({ stats, isLoadingStats: false })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch stats'
      set({ error: message, isLoadingStats: false })
    }
  },

  fetchRewards: async (params) => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingRewards: true, error: null })
    try {
      const response = await collaboratorDashboardApi.getRewards(collaboratorId, params)
      set({
        rewards: response.items,
        rewardsTotal: response.total,
        rewardsPage: response.page,
        rewardsPerPage: response.perPage,
        rewardsTotalPages: response.totalPages,
        isLoadingRewards: false,
      })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch rewards'
      set({ error: message, isLoadingRewards: false })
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

  fetchPayouts: async (params) => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingPayouts: true, error: null })
    try {
      const response = await fulfillmentsApi.getPayouts({ collaboratorId, ...params })
      set({
        payouts: response.items,
        payoutsTotal: response.total,
        payoutsPage: response.page,
        payoutsPerPage: response.perPage,
        payoutsTotalPages: response.totalPages,
        isLoadingPayouts: false,
      })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch payouts'
      set({ error: message, isLoadingPayouts: false })
    }
  },

  clearError: () => set({ error: null }),

  // === Reporting Actions ===

  fetchDashboardSummary: async () => {
    const { collaboratorId } = get()
    if (!collaboratorId) {
      set({ error: 'Collaborator ID not set' })
      return
    }

    set({ isLoadingReporting: true, error: null })
    try {
      // Fetch balance by currency and status, this month, and last month in parallel
      const [balanceResponse, thisMonthResponse, lastMonthResponse] = await Promise.all([
        reportingApi.query({
          entity: 'obligations',
          metrics: ['sum:value'],
          dimensions: ['currency', 'status'],
          filters: [['is', 'collaboratorId', [collaboratorId]]],
        }),
        reportingApi.query({
          entity: 'obligations',
          metrics: ['sum:value'],
          dimensions: ['currency'],
          date_range: 'month',
          filters: [
            ['is', 'collaboratorId', [collaboratorId]],
            ['is', 'status', ['approved', 'complete']],
          ],
        }),
        reportingApi.query({
          entity: 'obligations',
          metrics: ['sum:value'],
          dimensions: ['currency'],
          date_range: 'previous:month',
          filters: [
            ['is', 'collaboratorId', [collaboratorId]],
            ['is', 'status', ['approved', 'complete']],
          ],
        }),
      ])

      const balanceSummary = combineBalanceData(balanceResponse, thisMonthResponse, lastMonthResponse)
      set({ balanceSummary, isLoadingReporting: false })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch dashboard summary'
      set({ error: message, isLoadingReporting: false })
    }
  },

  fetchEarningsData: async (timeRange: string) => {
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

      const response = await reportingApi.query({
        entity: 'obligations',
        metrics: ['sum:value'],
        dimensions: ['currency', timeDimension],
        date_range: toDateRange(timeRange),
        filters: [
          ['is', 'collaboratorId', [collaboratorId]],
          ['is', 'status', ['approved', 'complete']],
        ],
        order_by: [[timeDimension, 'asc']],
      })

      const earningsChartData = toChartData(response, { pivotOn: 'currency' })
      set({ earningsChartData, isLoadingReporting: false })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch earnings data'
      set({ error: message, isLoadingReporting: false })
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
          date_range: { current: 'month', previous: 'previous:month' },
          filters: [['is', 'collaboratorId', [collaboratorId]]],
        }),
      ])

      const activityChartData = toChartData(chartResponse, { pivotOn: 'type' })
      const activityCounts = toActivityCounts(countsResponse)

      set({ activityChartData, activityCounts, isLoadingReporting: false })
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

      const standingPercentile = extractPercentile(response)
      set({ standingPercentile })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to fetch standing data'
      set({ error: message })
    }
  },
}))
