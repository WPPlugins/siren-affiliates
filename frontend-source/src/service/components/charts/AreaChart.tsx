import { useMemo, useState } from 'react'
import {
  AreaChart as RechartsAreaChart,
  Area,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  Legend,
} from 'recharts'

export interface AreaChartDataPoint {
  label: string
  [key: string]: string | number
}

export interface AreaChartSeries {
  dataKey: string
  name: string
  color: string
  /** Optional formatter for tooltip values (e.g., to include currency symbol) */
  formatValue?: (value: number) => string
}

interface AreaChartProps {
  data: AreaChartDataPoint[]
  /** Single series: just pass dataKey. Multiple series: pass series array instead. */
  dataKey?: string
  /** For multiple series, define each with its own color and label */
  series?: AreaChartSeries[]
  xAxisKey?: string
  height?: number
  /** Used for single series mode */
  color?: string
  formatValue?: (value: number) => string
  formatLabel?: (label: string) => string
  showGrid?: boolean
  showYAxis?: boolean
  showLegend?: boolean
}

const DEFAULT_COLORS = [
  '#22c55e',  // Green (matching --primary)
  '#10b981',  // Emerald
  '#0ea5e9',  // Sky blue
  '#eab308',  // Amber
  '#a855f7',  // Purple
]

/**
 * Styled area chart component that matches the app's design system.
 * Supports both single and multiple data series with interactive legend.
 */
export function AreaChart({
  data,
  dataKey = 'value',
  series,
  xAxisKey = 'label',
  height = 200,
  color = 'hsl(var(--primary))',
  formatValue = (v) => v.toString(),
  formatLabel = (l) => l,
  showGrid = true,
  showYAxis = true,
  showLegend = true,
}: AreaChartProps) {
  // Generate unique ID for this chart instance to avoid gradient ID collisions
  // Using a random string instead of useId() because useId() produces colons which are problematic in SVG URLs
  const chartId = useMemo(() => `chart-${Math.random().toString(36).slice(2, 9)}`, [])

  // Sanitize dataKey to create valid SVG IDs (no spaces or special chars)
  const sanitizeId = (str: string) => str.replace(/[^a-zA-Z0-9]/g, '-')

  // Determine if we're in multi-series mode
  const isMultiSeries = series && series.length > 0
  const effectiveSeries: AreaChartSeries[] = isMultiSeries
    ? series
    : [{ dataKey, name: dataKey, color }]

  // Track which series are visible (all visible by default)
  const [hiddenSeries, setHiddenSeries] = useState<Set<string>>(new Set())

  const toggleSeries = (dataKey: string) => {
    setHiddenSeries((prev) => {
      const next = new Set(prev)
      if (next.has(dataKey)) {
        next.delete(dataKey)
      } else {
        next.add(dataKey)
      }
      return next
    })
  }

  const visibleSeries = effectiveSeries.filter((s) => !hiddenSeries.has(s.dataKey))

  return (
    <ResponsiveContainer width="100%" height={height}>
      <RechartsAreaChart
        data={data}
        margin={{ top: 10, right: 10, left: 0, bottom: 0 }}
      >
        <defs>
          {effectiveSeries.map((s, index) => (
            <linearGradient
              key={`gradient-${s.dataKey}`}
              id={`${chartId}-${sanitizeId(s.dataKey)}`}
              x1="0"
              y1="0"
              x2="0"
              y2="1"
            >
              <stop
                offset="0%"
                stopColor={s.color || DEFAULT_COLORS[index % DEFAULT_COLORS.length]}
                stopOpacity={0.3}
              />
              <stop
                offset="100%"
                stopColor={s.color || DEFAULT_COLORS[index % DEFAULT_COLORS.length]}
                stopOpacity={0.05}
              />
            </linearGradient>
          ))}
        </defs>
        {showGrid && (
          <CartesianGrid
            strokeDasharray="3 3"
            stroke="hsl(var(--border))"
            vertical={false}
          />
        )}
        <XAxis
          dataKey={xAxisKey}
          tickFormatter={formatLabel}
          stroke="hsl(var(--muted-foreground))"
          fontSize={12}
          tickLine={false}
          axisLine={false}
          dy={10}
        />
        {showYAxis && (
          <YAxis
            tickFormatter={formatValue}
            stroke="hsl(var(--muted-foreground))"
            fontSize={12}
            tickLine={false}
            axisLine={false}
            width={70}
          />
        )}
        <Tooltip
          content={({ active, payload, label }) => {
            if (!active || !payload?.length) return null
            return (
              <div className="rounded-lg border bg-background p-3 shadow-md">
                <p className="text-xs text-muted-foreground mb-2">{formatLabel(String(label ?? ''))}</p>
                <div className="space-y-1">
                  {payload.map((entry) => {
                    // Find the series config to use its specific formatter if available
                    const seriesConfig = effectiveSeries.find((s) => s.dataKey === entry.dataKey)
                    const seriesFormatter = seriesConfig?.formatValue || formatValue
                    return (
                      <div key={entry.dataKey} className="flex items-center gap-2">
                        <div
                          className="h-2.5 w-2.5 rounded-full"
                          style={{ backgroundColor: entry.color }}
                        />
                        <span className="text-xs text-muted-foreground">{entry.name}:</span>
                        <span className="text-sm font-medium">
                          {seriesFormatter(entry.value as number)}
                        </span>
                      </div>
                    )
                  })}
                </div>
              </div>
            )
          }}
        />
        {isMultiSeries && showLegend && (
          <Legend
            content={() => (
              <div className="flex justify-center gap-4 pt-4">
                {effectiveSeries.map((s, index) => {
                  const isHidden = hiddenSeries.has(s.dataKey)
                  const seriesColor = s.color || DEFAULT_COLORS[index % DEFAULT_COLORS.length]
                  return (
                    <button
                      key={s.dataKey}
                      type="button"
                      onClick={() => toggleSeries(s.dataKey)}
                      className={`flex items-center gap-2 px-2 py-1 rounded-md transition-all hover:bg-accent ${
                        isHidden ? 'opacity-40' : ''
                      }`}
                    >
                      <div
                        className={`h-3 w-3 rounded-full transition-all ${isHidden ? 'ring-2 ring-offset-2 ring-offset-background' : ''}`}
                        style={{
                          backgroundColor: isHidden ? 'transparent' : seriesColor,
                          borderColor: seriesColor,
                          borderWidth: isHidden ? 2 : 0,
                          borderStyle: 'solid',
                        }}
                      />
                      <span className={`text-sm ${isHidden ? 'text-muted-foreground line-through' : 'text-foreground'}`}>
                        {s.name}
                      </span>
                    </button>
                  )
                })}
              </div>
            )}
          />
        )}
        {visibleSeries.map((s) => {
          const originalIndex = effectiveSeries.findIndex((es) => es.dataKey === s.dataKey)
          return (
            <Area
              key={s.dataKey}
              type="monotone"
              dataKey={s.dataKey}
              name={s.name}
              stroke={s.color || DEFAULT_COLORS[originalIndex % DEFAULT_COLORS.length]}
              strokeWidth={2}
              fill={`url(#${chartId}-${sanitizeId(s.dataKey)})`}
            />
          )
        })}
      </RechartsAreaChart>
    </ResponsiveContainer>
  )
}
