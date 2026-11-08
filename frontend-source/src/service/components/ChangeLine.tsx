import { ArrowDownRight, ArrowRight, ArrowUpRight } from 'lucide-react'
import { sentence, type Change } from '@service/utils/month-comparison'

const TONES = {
  up: 'text-green-700 dark:text-green-400',
  down: 'text-red-700 dark:text-red-400',
  same: 'text-muted-foreground',
}

interface ChangeLineProps {
  change: Change
  /** Words before the change, such as a count. */
  prefix?: string
  /** A neutral line draws no color, for a number that is not good or bad by moving. */
  tone?: 'meaningful' | 'neutral'
  className?: string
}

/** One line on how a number this month so far compares with the same point last month. */
export function ChangeLine({ change, prefix, tone = 'meaningful', className = '' }: ChangeLineProps) {
  const Icon = change.direction === 'up' ? ArrowUpRight : change.direction === 'down' ? ArrowDownRight : ArrowRight
  const color = tone === 'meaningful' ? TONES[change.direction] : 'text-muted-foreground'

  return (
    <p className={`flex items-start gap-1 text-xs ${color} ${className}`.trim()}>
      <Icon className="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />
      <span>{prefix ? `${prefix}, ${change.text}` : sentence(change.text)}</span>
    </p>
  )
}
