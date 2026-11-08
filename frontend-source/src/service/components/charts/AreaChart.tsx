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
  type XAxisProps,
} from 'recharts'
import { ChartTooltipCard, TouchAction } from './ChartTooltip'
import { tipLineName } from './tipLineName'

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
  /** What the hover calls this line. Defaults to `name`, which the legend also uses. */
  tipName?: string
  /** Reads the bucket named by `dateKey` in the comparison, so the hover says `vs <bucket>`. */
  compare?: boolean
  muted?: boolean
  dateKey?: string
}

interface AreaChartProps {
  data: AreaChartDataPoint[]
  /** Single series: just pass dataKey. Multiple series: pass series array instead. */
  dataKey?: string
  /** For multiple series, define each with its own color and label */
  series?: AreaChartSeries[]
  xAxisKey?: string
  height?: number | `${number}%`
  /** Which ticks the X axis draws. Recharts picks them unevenly by default. */
  xAxisInterval?: XAxisProps['interval']
  /** Room to the plot's right, so a label on the last point fits. */
  marginRight?: number
  /** Used for single series mode */
  color?: string
  formatValue?: (value: number) => string
  formatLabel?: (label: string) => string
  showGrid?: boolean
  showYAxis?: boolean
  showLegend?: boolean
  onPointClick?: (row: AreaChartDataPoint) => void
  pointActionLabel?: string
}

interface AreaChartTooltipProps {
  active?: boolean
  // recharts hands these over untyped.
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  payload?: readonly any[]
  label?: unknown
  series: AreaChartSeries[]
  formatValue: (value: number) => string
  formatLabel: (label: string) => string
  touch?: boolean
  hasAction?: boolean
  pointActionLabel?: string
  onPointClick?: (row: AreaChartDataPoint) => void
}

/** The bucket label, then a name and value for each line. A click shows on the cursor, not in words. */
export function AreaChartTooltip({ active, payload, label, series, formatValue, formatLabel, touch, hasAction, pointActionLabel, onPointClick }: AreaChartTooltipProps) {
  if (!active || !payload?.length) return null
  const order = (key: unknown) => series.findIndex((s) => s.dataKey === key)
  const dated = series.find((s) => s.dateKey && !s.muted) ?? series.find((s) => s.dateKey)
  const title = dated?.dateKey ? String(payload[0].payload?.[dated.dateKey] ?? '') : formatLabel(String(label ?? ''))
  const lines = [...payload]
    .filter((entry) => entry.value != null)
    .sort((a, b) => order(a.dataKey) - order(b.dataKey))
    .map((entry) => {
      const config = series.find((s) => s.dataKey === entry.dataKey)
      return {
        key: String(entry.dataKey),
        color: entry.color,
        name: tipLineName(config, entry.payload, String(entry.name ?? '')),
        value: (config?.formatValue || formatValue)(entry.value as number),
        muted: config?.muted,
      }
    })
  return (
    <ChartTooltipCard
      title={title}
      lines={lines}
      action={touch && hasAction ? <TouchAction label={pointActionLabel ?? 'Records'} onClick={() => onPointClick?.(payload[0].payload)} /> : undefined}
    />
  )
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
  xAxisInterval,
  marginRight = 10,
  color = 'hsl(var(--primary))',
  formatValue = (v) => v.toString(),
  formatLabel = (l) => l,
  showGrid = true,
  showYAxis = true,
  showLegend = true,
  onPointClick,
  pointActionLabel,
}: AreaChartProps) {
  const touch = useMemo(() => window.matchMedia?.('(hover: none)')?.matches ?? false, [])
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
        onClick={touch || !onPointClick ? undefined : (s) => { if (s?.activeTooltipIndex != null) onPointClick(data[Number(s.activeTooltipIndex)]) }}
        style={onPointClick && !touch ? { cursor: 'pointer' } : undefined}
        margin={{ top: 10, right: marginRight, left: 0, bottom: 0 }}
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
                stopOpacity={s.muted ? 0.12 : 0.3}
              />
              <stop
                offset="100%"
                stopColor={s.color || DEFAULT_COLORS[index % DEFAULT_COLORS.length]}
                stopOpacity={s.muted ? 0.02 : 0.05}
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
          interval={xAxisInterval}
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
          trigger={touch ? 'click' : 'hover'}
          offset={18}
          wrapperStyle={touch ? { pointerEvents: 'auto' } : undefined}
          content={(p) => (
            <AreaChartTooltip
              {...p}
              series={effectiveSeries}
              formatValue={formatValue}
              formatLabel={formatLabel}
              touch={touch}
              hasAction={!!onPointClick}
              pointActionLabel={pointActionLabel}
              onPointClick={onPointClick}
            />
          )}
        />
        {isMultiSeries && showLegend && (
          <Legend
            content={() => (
              <div className="flex flex-wrap justify-center gap-x-4 gap-y-1 pt-4">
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
        {[...visibleSeries].sort((a, b) => Number(!!b.muted) - Number(!!a.muted)).map((s) => {
          const originalIndex = effectiveSeries.findIndex((es) => es.dataKey === s.dataKey)
          return (
            <Area
              key={s.dataKey}
              type="monotone"
              dataKey={s.dataKey}
              name={s.name}
              stroke={s.color || DEFAULT_COLORS[originalIndex % DEFAULT_COLORS.length]}
              strokeWidth={s.muted ? 1.5 : 2}
              fill={`url(#${chartId}-${sanitizeId(s.dataKey)})`}
            />
          )
        })}
      </RechartsAreaChart>
    </ResponsiveContainer>
  )
}
