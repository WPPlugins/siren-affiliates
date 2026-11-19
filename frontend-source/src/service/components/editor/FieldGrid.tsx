import type { ReactNode } from 'react'
import { cn } from '@service/components/lib/utils'

/**
 * How many short fields sit side by side. The screen around an editor holds a
 * flowchart column from 1024 wide, so the room for fields is narrow from 1024
 * to 1279 and wide from 1280. `two` and `three` give one column in that
 * narrow band, two from 768 to 1023, and the full count from 1280.
 */
const COLUMNS = {
  two: 'md:max-lg:grid-cols-2 xl:grid-cols-2',
  three: 'md:max-lg:grid-cols-2 xl:grid-cols-3',
} as const

/**
 * A row of short fields, such as selects, numbers and toggles. A long field
 * takes `col-span-full`, so it keeps the whole row.
 */
export function FieldGrid({ columns = 'two', className, children }: { columns?: keyof typeof COLUMNS; className?: string; children: ReactNode }): ReactNode {
  return <div className={cn('grid items-start gap-x-4 gap-y-3 [&>*]:min-w-0', COLUMNS[columns], className)}>{children}</div>
}

/**
 * The bar of actions at the foot of an editor screen. From 768 wide it sticks to the bottom
 * of the window, so the buttons stay in view while the cards scroll. On a
 * screen shorter than its window it rests at the bottom of the window, so the
 * buttons never move to follow the cards.
 */
export function EditorFooterBar({ children, className, ...rest }: { children: ReactNode; className?: string } & React.HTMLAttributes<HTMLDivElement>): ReactNode {
  return (
    <div
      {...rest}
      className={cn('z-20 md:sticky md:bottom-0 -mx-4 mt-auto flex flex-wrap items-center gap-2 border-t bg-background/95 px-4 py-2 backdrop-blur md:-mx-6 md:px-6', className)}
    >
      {children}
    </div>
  )
}
