import type { ReactNode } from 'react'
import { Card } from '@service/components/ui'
import { cn } from '@service/components/lib/utils'
import { EditorChip } from './EditorSectionCard'
import type { SectionChip } from './types'

export interface EditorSummaryRow {
  key: string
  label: string
  text: string
  /** The row reads as a quiet fact, such as "No conditions". */
  muted?: boolean
  /** The row's words are still loading. */
  loading?: boolean
  /** Facts under the answer, drawn as a closed card's chips, such as "Condition set Big sellers". */
  chips?: SectionChip[]
}

/**
 * The block above an edit screen's cards that says in one plain sentence per
 * row what the record does: a quiet label and the answer at the cards'
 * headline size. Beside the sentences the label column is as wide as its
 * longest label, and never under 7rem, so no label wraps. Each label sits
 * on its sentence's baseline. On a phone each
 * label sits above its sentence, with more room between rows than inside one. The distributor's "What this pays" and the
 * notification's "What this sends" are this block.
 */
export function EditorSummaryCard({
  id,
  heading,
  rows,
  testId,
  headingHidden = false,
  look = 'summary',
}: {
  id: string
  heading: string
  rows: EditorSummaryRow[]
  testId?: string
  /** The heading is for screen readers only, since a toggle above the card already names it. */
  headingHidden?: boolean
  /**
   * "card" heads it as a view page's cards are, with the program view's
   * "Configuration" title and room. The title names its own 16px size, since
   * the WordPress admin sets Siren's screens to 13px and a title with no size
   * would take it.
   */
  look?: 'summary' | 'card'
}): ReactNode {
  return (
    <Card className={look === 'card' ? 'p-6' : 'px-4 py-3'} aria-labelledby={id} data-testid={testId}>
      <h2 id={id} className={headingHidden ? 'sr-only' : look === 'card' ? 'text-base font-semibold leading-none tracking-tight' : 'text-lg font-semibold'}>
        {heading}
      </h2>
      <dl
        className={cn(
          'grid items-baseline gap-y-3 text-sm sm:grid-cols-[minmax(7rem,max-content)_1fr] sm:gap-x-6 sm:gap-y-1.5',
          !headingHidden && (look === 'card' ? 'mt-4' : 'mt-2'),
        )}
      >
        {rows.map((row) => (
          <div key={row.key} className="space-y-0.5 sm:contents">
            <dt className="text-muted-foreground sm:whitespace-nowrap">{row.label}</dt>
            <dd aria-busy={row.loading || undefined} className={cn('text-base font-medium', row.muted && 'font-normal text-muted-foreground')}>
              {row.text}
              {row.chips && row.chips.length > 0 ? (
                <ul className={cn('flex flex-wrap gap-1.5 font-normal', row.text !== '' && 'mt-1.5')}>
                  {row.chips.map((chip, index) => (
                    <li key={`${chip.label ?? ''}${chip.text}${index}`}>
                      <EditorChip chip={chip} />
                    </li>
                  ))}
                </ul>
              ) : null}
            </dd>
          </div>
        ))}
      </dl>
    </Card>
  )
}
