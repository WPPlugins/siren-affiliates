import type { ReactNode } from 'react'

export interface TipLine {
  key: string
  color?: string
  name: string
  value: string
  muted?: boolean
}

/** What a chart's hover holds: the bucket label, then a name and a value for each line. Nothing else. */
export function ChartTooltipCard({ title, lines, action }: { title?: string; lines: TipLine[]; action?: ReactNode }) {
  return (
    <div className="w-max max-w-[min(240px,calc(100vw-48px))] rounded-md border bg-background px-2 py-1.5 text-xs leading-tight shadow-md">
      {title ? <p className="mb-1 whitespace-nowrap text-[11px] text-muted-foreground">{title}</p> : null}
      <div className="space-y-0.5">
        {lines.map((line) => (
          <div key={line.key} className={`flex items-center gap-1.5 whitespace-nowrap ${line.muted ? 'text-muted-foreground' : ''}`}>
            <span className="h-2 w-2 shrink-0 rounded-full" style={{ backgroundColor: line.color }} />
            <span className="min-w-0 truncate text-muted-foreground">{line.name}</span>
            <span className={`ml-auto pl-3 tabular-nums ${line.muted ? '' : 'font-medium text-foreground'}`}>{line.value}</span>
          </div>
        ))}
      </div>
      {action}
    </div>
  )
}

/** Touch screens have no cursor to show a click, so they get one short button. */
export function TouchAction({ label, onClick }: { label: string; onClick: () => void }) {
  return (
    <button type="button" className="mt-1.5 text-[11px] font-medium underline underline-offset-2" onClick={onClick}>
      {label}
    </button>
  )
}
