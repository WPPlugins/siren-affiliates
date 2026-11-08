import type { ReactNode } from 'react'
import { cn } from '@service/components/lib/utils'

/**
 * Columns for the cards on a record screen. Tables with a few columns, long
 * timelines, notes feeds and flow charts stay outside it, at full width.
 *
 * - `two`: short cards (a handful of label and value rows). Two columns from
 *   tablet width up.
 * - `three`: the same, with a third column from 1280 up. Use it for a group of
 *   three cards.
 * - `pair`: short tables and lists. Two columns from 1280 up.
 * - `wide`: tables with six columns or long values. Two columns from 1440 up.
 *   At 1280 each half is about 440px and the cells wrap, so they stack.
 *
 * A card that should span a row takes `col-span-full`.
 */
const COLUMNS = {
  two: 'md:grid-cols-2',
  three: 'md:grid-cols-2 xl:grid-cols-3',
  pair: 'xl:grid-cols-2 items-start',
  wide: 'min-[1440px]:grid-cols-2 items-start',
} as const

export function CardColumns({
  columns = 'two',
  className,
  children,
}: {
  columns?: keyof typeof COLUMNS
  className?: string
  children: ReactNode
}) {
  return <div className={cn('grid gap-6 [&>*]:min-w-0', COLUMNS[columns], className)}>{children}</div>
}
