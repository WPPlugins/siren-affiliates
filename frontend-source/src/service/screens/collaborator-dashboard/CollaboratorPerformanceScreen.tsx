import { useState, useMemo, useEffect } from 'react'
import {
  TrendingUp,
  TrendingDown,
  Link2,
  FileText,
  ShoppingCart,
  ClipboardList,
  Tag,
  ArrowUpDown,
  ArrowUp,
  ArrowDown,
  Minus,
} from 'lucide-react'
import { AreaChart } from '@service/components/charts'
import {
  Button,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  LoadingSpinner,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help/HelpTooltip'
import { HelpDrawer } from '@service/components/help/HelpDrawer'
import type { HelpTopic } from '@service/components/help/help-content'
import type { Engagement } from '@core/types/engagement'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'
import type { ComparisonData } from '@service/utils/reporting-helpers'
import { useTranslation } from '@service/i18n'

// =============================================================================
// CONSTANTS
// =============================================================================

const CHART_COLORS = [
  '#22c55e',  // Green
  '#10b981',  // Emerald
  '#0ea5e9',  // Sky blue
  '#eab308',  // Amber
  '#a855f7',  // Purple
]

/** How many of the most recent engagements the Recent Activity table loads. */
const RECENT_ACTIVITY_LIMIT = 100

const TIME_RANGE_OPTIONS = [
  { value: 'this-month', label: 'This month' },
  { value: 'last-month', label: 'Last month' },
  { value: '3', label: 'Last 3 months' },
  { value: '6', label: 'Last 6 months' },
  { value: '12', label: 'Last 12 months' },
]

// =============================================================================
// TYPES
// =============================================================================

interface EngagementRecord {
  id: number
  type: 'site_visit' | 'content_view' | 'product_sale' | 'form_submission' | 'coupon_use'
  description: string
  date: string
  converted: boolean
}

// =============================================================================
// HELPERS
// =============================================================================

/**
 * Maps an API Engagement to a display EngagementRecord.
 *
 * The engagement type is not tracked on the engagement record itself (it's a
 * property of the trigger strategy, stored on ProgramEngagementType). We derive
 * a best-effort display type from available data.
 */
function toEngagementRecord(engagement: Engagement): EngagementRecord {
  const hasConversion = engagement.status === 'complete' || !!engagement.conversionId

  let type: EngagementRecord['type'] = 'site_visit'
  let description = ''

  if (engagement.conversionId) {
    type = 'product_sale'
    description = `Conversion #${engagement.conversionId}`
  } else if (engagement.customerIdentifier) {
    type = 'site_visit'
    description = `Referred visit from ${engagement.customerIdentifier}`
  } else {
    type = 'site_visit'
    description = 'Engagement recorded'
  }

  return {
    id: engagement.id,
    type,
    description,
    date: engagement.dateCreated,
    converted: hasConversion,
  }
}

function formatNumber(num: number): string {
  return new Intl.NumberFormat('en-US').format(num)
}

function formatDate(dateString: string): string {
  return new Date(dateString).toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

function formatTime(dateString: string): string {
  return new Date(dateString).toLocaleTimeString('en-US', {
    hour: 'numeric',
    minute: '2-digit',
  })
}

// =============================================================================
// SUB-COMPONENTS
// =============================================================================

interface StatCardProps {
  label: string
  data: ComparisonData
  icon: React.ElementType
  helpTopic?: HelpTopic
  onLearnMore?: (topic: HelpTopic) => void
}

function StatCard({ label, data, icon: Icon, helpTopic, onLearnMore }: StatCardProps) {
  const isUp = data.changePercent > 0

  return (
    <Card>
      <CardContent className="pt-6">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2 text-muted-foreground">
            <Icon className="h-4 w-4" />
            <span className="text-sm">
              {label}
              {helpTopic && onLearnMore && (
                <HelpTooltip topic={helpTopic} onLearnMore={onLearnMore} />
              )}
            </span>
          </div>
          {data.changePercent !== 0 && (
            <div className={`flex items-center gap-1 text-xs ${isUp ? 'text-green-600' : 'text-red-600'}`}>
              {isUp ? <TrendingUp className="h-3 w-3" /> : <TrendingDown className="h-3 w-3" />}
              {Math.abs(data.changePercent)}%
            </div>
          )}
        </div>
        <div className="text-2xl font-bold mt-1">{formatNumber(data.current)}</div>
        <div className="text-xs text-muted-foreground">
          vs {formatNumber(data.previous)} last period
        </div>
      </CardContent>
    </Card>
  )
}

function CompetitivePositionCard({ percentile, onLearnMore }: {
  percentile: number | null
  onLearnMore: (topic: HelpTopic) => void
}) {
  const topPercent = percentile !== null ? 100 - percentile : null

  return (
    <Card>
      <CardContent className="pt-6">
        <div className="flex items-center justify-between">
          <div className="text-sm text-muted-foreground">
            Your Standing
            <HelpTooltip topic="collab-performance-standing" onLearnMore={onLearnMore} />
          </div>
          <div className="flex items-center gap-1 text-xs text-muted-foreground">
            <Minus className="h-3 w-3" />
            Stable
          </div>
        </div>
        <div className="text-2xl font-bold mt-1">
          {topPercent !== null ? `Top ${topPercent}%` : '--'}
        </div>
        <div className="text-xs text-muted-foreground">of active partners</div>
      </CardContent>
    </Card>
  )
}

// =============================================================================
// ENGAGEMENT HISTORY TABLE
// =============================================================================

type SortField = 'date' | 'type' | 'converted'
type SortOrder = 'asc' | 'desc'

interface EngagementHistoryTableProps {
  data: EngagementRecord[]
  isLoading?: boolean
  onLearnMore: (topic: HelpTopic) => void
}

function EngagementHistoryTable({ data, isLoading, onLearnMore }: EngagementHistoryTableProps) {
  const { translate } = useTranslation()
  const typeLabels: Record<EngagementRecord['type'], string> = {
    site_visit: translate('Site Visit'),
    content_view: translate('Content View'),
    product_sale: translate('Product Sale'),
    form_submission: translate('Form Submission'),
    coupon_use: translate('Coupon Use'),
  }
  const [typeFilter, setTypeFilter] = useState<string>('all')
  const [sortField, setSortField] = useState<SortField | null>('date')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(10)

  const handleSort = (field: SortField) => {
    if (sortField === field) {
      setSortOrder(sortOrder === 'asc' ? 'desc' : 'asc')
    } else {
      setSortField(field)
      setSortOrder('desc')
    }
    setPage(1)
  }

  const handlePerPageChange = (value: string) => {
    setPerPage(parseInt(value))
    setPage(1)
  }

  const processedData = useMemo(() => {
    let result = [...data]

    // Filter
    if (typeFilter !== 'all') {
      result = result.filter((item) => item.type === typeFilter)
    }

    // Sort
    if (sortField) {
      result.sort((a, b) => {
        let comparison = 0
        switch (sortField) {
          case 'date':
            comparison = new Date(a.date).getTime() - new Date(b.date).getTime()
            break
          case 'type':
            comparison = a.type.localeCompare(b.type)
            break
          case 'converted':
            comparison = (a.converted ? 1 : 0) - (b.converted ? 1 : 0)
            break
        }
        return sortOrder === 'asc' ? comparison : -comparison
      })
    }

    return result
  }, [data, typeFilter, sortField, sortOrder])

  const totalPages = Math.ceil(processedData.length / perPage)
  const paginatedData = processedData.slice((page - 1) * perPage, page * perPage)

  const SortableHeader = ({ label, field, helpTopic }: { label: string; field: SortField; helpTopic?: HelpTopic }) => {
    const isActive = sortField === field
    return (
      <th className="py-3 px-4 text-sm font-medium text-muted-foreground text-left">
        <button
          onClick={() => handleSort(field)}
          className="inline-flex items-center gap-1 hover:text-foreground"
        >
          {label}
          {helpTopic && <HelpTooltip topic={helpTopic} onLearnMore={onLearnMore} />}
          {isActive ? (
            sortOrder === 'asc' ? <ArrowUp className="h-4 w-4" /> : <ArrowDown className="h-4 w-4" />
          ) : (
            <ArrowUpDown className="h-4 w-4 opacity-50" />
          )}
        </button>
      </th>
    )
  }

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <CardTitle>
              Recent Activity
              <HelpTooltip topic="collab-performance-activity" onLearnMore={onLearnMore} />
            </CardTitle>
            <CardDescription>
              Your {RECENT_ACTIVITY_LIMIT} most recent engagements. A visitor counts once for each program you are enrolled in.
            </CardDescription>
          </div>
          <Select value={typeFilter} onValueChange={(v) => { setTypeFilter(v); setPage(1) }}>
            <SelectTrigger aria-label={translate('Filter by activity type')} className="w-[180px]">
              <SelectValue placeholder={translate('Activity type')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Activity</SelectItem>
              <SelectItem value="site_visit">Site Visits</SelectItem>
              <SelectItem value="content_view">Content Views</SelectItem>
              <SelectItem value="product_sale">Product Sales</SelectItem>
              <SelectItem value="form_submission">Form Submissions</SelectItem>
              <SelectItem value="coupon_use">Coupon Uses</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardHeader>
      <CardContent>
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b">
                <SortableHeader label="Date" field="date" />
                <SortableHeader label="Type" field="type" helpTopic="collab-performance-type" />
                <th className="py-3 px-4 text-sm font-medium text-muted-foreground text-left">Details</th>
                <SortableHeader label="Converted" field="converted" helpTopic="collab-performance-converted" />
              </tr>
            </thead>
            <tbody>
              {isLoading ? (
                <tr>
                  <td colSpan={4} className="py-8 text-center">
                    <LoadingSpinner />
                  </td>
                </tr>
              ) : paginatedData.length === 0 ? (
                <tr>
                  <td colSpan={4} className="py-8 text-center text-muted-foreground">
                    No activity found.
                  </td>
                </tr>
              ) : (
                paginatedData.map((item) => (
                  <tr key={item.id} className="border-b last:border-0 hover:bg-muted/50">
                    <td className="py-3 px-4">
                      <div className="text-sm">{formatDate(item.date)}</div>
                      <div className="text-xs text-muted-foreground">{formatTime(item.date)}</div>
                    </td>
                    <td className="py-3 px-4 text-sm">
                      {typeLabels[item.type]}
                    </td>
                    <td className="py-3 px-4 text-sm text-muted-foreground">
                      {item.description}
                    </td>
                    <td className="py-3 px-4">
                      {item.converted ? (
                        <span className="status-badge status-green">Yes</span>
                      ) : (
                        <span className="status-badge status-gray">No</span>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        <div className="flex flex-wrap items-center justify-between gap-2 mt-4">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <p className="text-sm text-muted-foreground">
              Showing {processedData.length === 0 ? 0 : (page - 1) * perPage + 1} to{' '}
              {Math.min(page * perPage, processedData.length)} of {processedData.length} results
            </p>
            <div className="flex items-center gap-2">
              <span className="text-sm text-muted-foreground">{'Per page:'}</span>
              <Select value={perPage.toString()} onValueChange={handlePerPageChange}>
                <SelectTrigger aria-label={translate('Rows per page')} className="w-[80px] h-8">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="10">10</SelectItem>
                  <SelectItem value="25">25</SelectItem>
                  <SelectItem value="50">50</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
          {totalPages > 1 && (
            <div className="flex gap-2">
              <Button
                variant="outline"
                size="sm"
                disabled={page === 1}
                onClick={() => setPage(page - 1)}
              >
                {'Previous'}
              </Button>
              <Button
                variant="outline"
                size="sm"
                disabled={page === totalPages}
                onClick={() => setPage(page + 1)}
              >
                {'Next'}
              </Button>
            </div>
          )}
        </div>
      </CardContent>
    </Card>
  )
}

// =============================================================================
// MAIN COMPONENT
// =============================================================================

/**
 * Performance screen showing the collaborator's activity metrics and trends.
 * Consolidates engagement tracking with aggregate performance stats.
 */
export function CollaboratorPerformanceScreen() {
  const { translate } = useTranslation()
  const {
    collaboratorId,
    activityChartData,
    activityCounts,
    standingPercentile,
    isLoadingReporting,
    engagements,
    isLoadingEngagements,
    fetchActivityData,
    fetchStandingData,
    fetchEngagements,
  } = useCollaboratorDashboardStore()

  const [timeRange, setTimeRange] = useState('6')
  const [drawerTopic, setDrawerTopic] = useState<HelpTopic | null>(null)
  const handleLearnMore = (topic: HelpTopic) => setDrawerTopic(topic)

  // Fetch data on mount and when time range changes
  useEffect(() => {
    if (collaboratorId) {
      fetchActivityData(timeRange)
      fetchStandingData()
      // The table below sorts and pages in the browser, so it needs more than the
      // default page of ten. It shows the most recent engagements.
      fetchEngagements({ perPage: RECENT_ACTIVITY_LIMIT })
    }
  }, [collaboratorId, timeRange, fetchActivityData, fetchStandingData, fetchEngagements])

  // Map API engagements to display records
  const engagementRecords = useMemo(() => engagements.map(toEngagementRecord), [engagements])

  // Default comparison data when activityCounts is null
  const emptyData: ComparisonData = { current: 0, previous: 0, change: 0, changePercent: 0 }

  if (isLoadingReporting && !activityCounts) {
    return (
      <div className="flex items-center justify-center py-8">
        <LoadingSpinner />
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold">
          Performance
          <HelpTooltip topic="collab-performance" onLearnMore={handleLearnMore} />
        </h1>
        <p className="text-muted-foreground">
          Track your activity and see how you're performing.
        </p>
      </div>

      {/* Summary Stats */}
      <p className="text-sm text-muted-foreground">
        The counts below are for the current calendar month.
      </p>
      <div className={`grid gap-4 sm:grid-cols-2 lg:grid-cols-3 ${standingPercentile !== null ? 'xl:grid-cols-6' : 'xl:grid-cols-5'}`}>
        <StatCard
          label="Site Visits"
          data={activityCounts?.siteVisits || emptyData}
          icon={Link2}
        />
        <StatCard
          label="Content Views"
          data={activityCounts?.contentViews || emptyData}
          icon={FileText}
        />
        <StatCard
          label="Product Sales"
          data={activityCounts?.productSales || emptyData}
          icon={ShoppingCart}
        />
        <StatCard
          label="Form Submissions"
          data={activityCounts?.formSubmissions || emptyData}
          icon={ClipboardList}
        />
        <StatCard
          label="Coupon Uses"
          data={activityCounts?.couponUses || emptyData}
          icon={Tag}
        />
        {standingPercentile !== null && (
          <CompetitivePositionCard
            percentile={standingPercentile}
            onLearnMore={handleLearnMore}
          />
        )}
      </div>

      {/* Activity Trends Chart */}
      <Card>
        <CardHeader>
          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
              <CardTitle>Activity Trends</CardTitle>
              <CardDescription>Your engagement activity over time</CardDescription>
            </div>
            <Select value={timeRange} onValueChange={setTimeRange}>
              <SelectTrigger className="w-[160px]" aria-label="Time range">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {TIME_RANGE_OPTIONS.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </CardHeader>
        <CardContent>
          {activityChartData.length > 0 ? (
            <AreaChart
              data={activityChartData}
              height={280}
              series={[
                { dataKey: 'site_visit', name: 'Site Visits', color: CHART_COLORS[0] },
                { dataKey: 'content_view', name: 'Content Views', color: CHART_COLORS[1] },
                { dataKey: 'product_sale', name: 'Product Sales', color: CHART_COLORS[2] },
                { dataKey: 'coupon_use', name: 'Coupon Uses', color: CHART_COLORS[3] },
              ]}
              formatValue={formatNumber}
              showGrid
              showLegend
            />
          ) : (
            <div className="flex items-center justify-center h-[280px] text-muted-foreground">
              {isLoadingReporting ? <LoadingSpinner /> : translate('No data available')}
            </div>
          )}
        </CardContent>
      </Card>

      {/* Engagement History Table */}
      <EngagementHistoryTable
        data={engagementRecords}
        isLoading={isLoadingEngagements}
        onLearnMore={handleLearnMore}
      />

      {/* Help Drawer */}
      <HelpDrawer
        topic={drawerTopic}
        open={!!drawerTopic}
        onOpenChange={(open) => !open && setDrawerTopic(null)}
      />
    </div>
  )
}
