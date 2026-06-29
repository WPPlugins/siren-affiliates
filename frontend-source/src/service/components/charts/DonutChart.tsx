import { PieChart, Pie, Cell, ResponsiveContainer, Tooltip } from 'recharts'

export interface DonutChartDataPoint {
  name: string
  value: number
  color?: string
}

interface DonutChartProps {
  data: DonutChartDataPoint[]
  height?: number
  innerRadius?: number
  outerRadius?: number
  formatValue?: (value: number) => string
  showLegend?: boolean
  colors?: string[]
}

const DEFAULT_COLORS = [
  '#22c55e',  // Green (matching --primary)
  '#10b981',  // Emerald
  '#0ea5e9',  // Sky blue
  '#eab308',  // Amber
  '#a855f7',  // Purple
]

/**
 * Styled donut chart component that matches the app's design system.
 */
export function DonutChart({
  data,
  height = 200,
  innerRadius = 60,
  outerRadius = 80,
  formatValue = (v) => v.toString(),
  showLegend = true,
  colors = DEFAULT_COLORS,
}: DonutChartProps) {
  const total = data.reduce((sum, item) => sum + item.value, 0)

  return (
    <div className="flex items-center gap-4">
      <ResponsiveContainer width={height} height={height}>
        <PieChart>
          <Pie
            data={data}
            cx="50%"
            cy="50%"
            innerRadius={innerRadius}
            outerRadius={outerRadius}
            paddingAngle={2}
            dataKey="value"
          >
            {data.map((entry, index) => (
              <Cell
                key={`cell-${index}`}
                fill={entry.color || colors[index % colors.length]}
                strokeWidth={0}
              />
            ))}
          </Pie>
          <Tooltip
            content={({ active, payload }) => {
              if (!active || !payload?.length) return null
              const item = payload[0].payload as DonutChartDataPoint
              const percentage = total > 0 ? ((item.value / total) * 100).toFixed(1) : 0
              return (
                <div className="rounded-lg border bg-background p-2 shadow-md">
                  <p className="text-xs text-muted-foreground">{item.name}</p>
                  <p className="text-sm font-medium">
                    {formatValue(item.value)} ({percentage}%)
                  </p>
                </div>
              )
            }}
          />
        </PieChart>
      </ResponsiveContainer>
      {showLegend && (
        <div className="flex flex-col gap-2">
          {data.map((item, index) => (
            <div key={item.name} className="flex items-center gap-2">
              <div
                className="h-3 w-3 rounded-full"
                style={{ backgroundColor: item.color || colors[index % colors.length] }}
              />
              <span className="text-sm text-muted-foreground">{item.name}</span>
              <span className="text-sm font-medium">{formatValue(item.value)}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}
