import { useMemo, useState, type CSSProperties } from 'react'
import {
  Bar,
  BarChart as RechartsBarChart,
  CartesianGrid,
  Legend,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
  type XAxisProps,
} from 'recharts'
import { ChartTooltipCard, TouchAction } from './ChartTooltip'
import { tipLineName } from './tipLineName'

export interface BarChartSeries {
  dataKey: string
  name: string
  color: string
  formatValue?: (value: number) => string
  /** What the hover calls this bar. Defaults to `name`, which the legend also uses. */
  tipName?: string
  /** Reads the bucket named by `dateKey` in the comparison, so the hover says `vs <bucket>`. */
  compare?: boolean
  muted?: boolean
  dateKey?: string
}

const sanitizeId = (str: string) => str.replace(/[^a-zA-Z0-9]/g, '-')

interface ChartTooltipProps<Row> {
  active?: boolean
  // recharts hands these over untyped.
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  payload?: readonly any[]
  label?: unknown
  series: BarChartSeries[]
  labelKey?: string
  formatValue: (value: number) => string
  onPointClick?: (row: Row) => void
  touch?: boolean
  pointActionLabel?: string
}

/** The same tooltip AreaChart draws, for the bars beside it. */
export function BarChartTooltip<Row>({ active, payload, label, series, labelKey, formatValue, onPointClick, touch, pointActionLabel }: ChartTooltipProps<Row>) {
  if (!active || !payload?.length) return null
  const row = payload[0].payload
  const lines = payload
    .filter((entry) => entry.value != null)
    .map((entry) => {
      const config = series.find((s) => s.dataKey === entry.dataKey)
      return {
        key: String(entry.dataKey),
        color: config?.color || entry.color,
        name: tipLineName(config, entry.payload, String(entry.name ?? '')),
        value: (config?.formatValue || formatValue)(entry.value as number),
        muted: config?.muted,
      }
    })
  return (
    <ChartTooltipCard
      title={labelKey ? String(row[labelKey] ?? '') : String(label ?? '')}
      lines={lines}
      action={touch && onPointClick ? <TouchAction label={pointActionLabel ?? 'Records'} onClick={() => onPointClick(row)} /> : undefined}
    />
  )
}

/** The same legend AreaChart draws. Without `toggle`, its entries only say what each color is. */
export function BarChartLegend({ series, hidden, toggle }: { series: BarChartSeries[]; hidden?: Set<string>; toggle?: (key: string) => void }) {
  return (
    <div className="flex flex-wrap justify-center gap-x-4 gap-y-1 pt-4">
      {series.map((s) => {
        const isHidden = hidden?.has(s.dataKey)
        const dot: CSSProperties = {
          backgroundColor: isHidden ? 'transparent' : s.color,
          borderColor: s.color,
          borderWidth: isHidden ? 2 : 0,
          borderStyle: 'solid',
        }
        return (
          <button
            key={s.dataKey}
            type="button"
            onClick={() => toggle?.(s.dataKey)}
            className={`flex items-center gap-2 px-2 py-1 rounded-md transition-all hover:bg-accent ${isHidden ? 'opacity-40' : ''}`}
          >
            <div className={`h-3 w-3 rounded-full transition-all ${isHidden ? 'ring-2 ring-offset-2 ring-offset-background' : ''}`} style={dot} />
            <span className={`text-sm ${isHidden ? 'text-muted-foreground line-through' : 'text-foreground'}`}>{s.name}</span>
          </button>
        )
      })}
    </div>
  )
}

interface BarChartProps<Row> {
  data: Row[]
  series: BarChartSeries[]
  xAxisKey?: string
  tooltipLabelKey?: string
  pointActionLabel?: string
  height?: number | `${number}%`
  /** Which ticks the X axis draws. Recharts picks them unevenly by default. */
  xAxisInterval?: XAxisProps['interval']
  formatValue?: (value: number) => string
  stacked?: boolean
  onPointClick?: (row: Row) => void
}

/** Columns in the same language as AreaChart: the same grid, axes, tooltip, legend, gradient and colors. */
export function BarChart<Row extends object>({ data, series, xAxisKey = 'label', xAxisInterval, tooltipLabelKey, pointActionLabel, height = 280, formatValue = (v) => String(v), stacked = false, onPointClick }: BarChartProps<Row>) {
  const chartId = useMemo(() => `bars-${Math.random().toString(36).slice(2, 9)}`, [])
  const [hidden, setHidden] = useState<Set<string>>(new Set())
  const touch = useMemo(() => window.matchMedia?.('(hover: none)')?.matches ?? false, [])
  const toggle = (key: string) =>
    setHidden((prev) => {
      const next = new Set(prev)
      if (next.has(key)) next.delete(key)
      else next.add(key)
      return next
    })
  const shown = series.filter((s) => !hidden.has(s.dataKey))

  return (
    <ResponsiveContainer width="100%" height={height}>
      <RechartsBarChart
        data={data}
        margin={{ top: 10, right: 10, left: 0, bottom: 0 }}
        barGap={2}
        barCategoryGap={data.length > 20 ? '14%' : '26%'}
        onClick={touch || !onPointClick ? undefined : (s) => { if (s?.activeTooltipIndex != null) onPointClick(data[Number(s.activeTooltipIndex)]) }}
        style={onPointClick && !touch ? { cursor: 'pointer' } : undefined}
      >
        <defs>
          {series.map((s) => (
            <linearGradient key={s.dataKey} id={`${chartId}-${sanitizeId(s.dataKey)}`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor={s.color} stopOpacity={0.75} />
              <stop offset="100%" stopColor={s.color} stopOpacity={0.3} />
            </linearGradient>
          ))}
        </defs>
        <CartesianGrid strokeDasharray="3 3" stroke="hsl(var(--border))" vertical={false} />
        <XAxis dataKey={xAxisKey} interval={xAxisInterval} stroke="hsl(var(--muted-foreground))" fontSize={12} tickLine={false} axisLine={false} dy={10} />
        <YAxis tickFormatter={formatValue} stroke="hsl(var(--muted-foreground))" fontSize={12} tickLine={false} axisLine={false} width={70} />
        <Tooltip
          cursor={{ fill: 'hsl(var(--muted) / .5)' }}
          offset={18}
          trigger={touch ? 'click' : 'hover'}
          wrapperStyle={touch ? { pointerEvents: 'auto' } : undefined}
          content={(p) => <BarChartTooltip {...p} series={series} labelKey={tooltipLabelKey} formatValue={formatValue} onPointClick={onPointClick} touch={touch} pointActionLabel={pointActionLabel} />}
        />
        <Legend content={() => <BarChartLegend series={series} hidden={hidden} toggle={toggle} />} />
        {shown.map((s, i) => (
          <Bar
            key={s.dataKey}
            dataKey={s.dataKey}
            name={s.name}
            stackId={stacked ? 'a' : undefined}
            stroke={s.color}
            strokeWidth={1}
            fill={`url(#${chartId}-${sanitizeId(s.dataKey)})`}
            maxBarSize={36}
            radius={!stacked || i === shown.length - 1 ? [3, 3, 0, 0] : 0}
          />
        ))}
      </RechartsBarChart>
    </ResponsiveContainer>
  )
}
