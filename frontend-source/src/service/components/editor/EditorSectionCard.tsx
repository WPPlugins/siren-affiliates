import type { ReactNode } from 'react'
import { ChevronDown } from 'lucide-react'
import { Button, Card } from '@service/components/ui'
import type { SectionChip, SectionFacts } from './types'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'

export interface EditorSectionCardProps {
  /** Stable id for the card. The card renders `id="sec-{id}"` and its heading `id="h-{id}"`. */
  id: string
  /** The plain-language title, rendered as an h2. */
  title: string
  /** The app's technical term, rendered as secondary text under the title. */
  technicalTerm?: string
  /** A "?" help tooltip next to the title, usually a `HelpTooltip`. */
  help?: ReactNode
  /** A plan tag, such as "Plus", next to the title. */
  planTag?: string
  /** One plain sentence saying what the section is set to. Shown while the card is closed, when `facts` is not given. */
  summary: string
  /** The setting as a headline and one chip per fact. Shown while the card is closed, in place of `summary`. */
  facts?: SectionFacts
  /** Whether the card is open. The editor owns this, so a flowchart click can open a card. */
  open: boolean
  /** Called with the new open state when the person selects the chevron or the header. */
  onOpenChange: (open: boolean) => void
  /**
   * `card` shows the title, the setting while closed, and a chevron button named
   * "Open {title}" or "Close {title}" with `aria-expanded`. The whole header toggles.
   * `step` is the create wizard: always open, no summary and no toggle button.
   */
  variant?: 'card' | 'step'
  /**
   * The product tour spot the card carries, as `data-tour`, such as
   * `program-card-links` on the edit screen or `program-wizard-step` in the
   * wizard. Each name is listed in the tour spot catalog.
   */
  tourSpot?: string
  /**
   * What the card still needs, as a short prompt such as "Enter a name". The
   * card wears amber, says the prompt in its header and carries `data-needs`.
   * Use it for a requirement that has no step in the flowchart.
   */
  needs?: string
  /** The section's controls, rendered only while open. */
  children: ReactNode
}

/**
 * A collapsible section of the program or distributor editor.
 *
 * Closed, it shows the setting first: a quiet label, then the value one step
 * larger, then one chip per fact. The whole header is the click target, and
 * its chevron button is the real control for keyboard and screen readers.
 * Open, it shows the controls. The same component is a step of the create wizard.
 */
export function EditorSectionCard({
  id,
  title,
  technicalTerm,
  help,
  planTag,
  summary,
  facts,
  open,
  onOpenChange,
  variant = 'card',
  tourSpot,
  needs,
  children,
}: EditorSectionCardProps): ReactNode {
  const { translate } = useTranslation()
  const isStep = variant === 'step'
  const showControls = isStep || open
  const contentId = `c-${id}`

  const closedCard = !isStep && !open

  return (
    <Card
      id={`sec-${id}`}
      data-tour={tourSpot}
      data-needs={needs ? 'true' : undefined}
      className={cn(
        'relative scroll-mt-20 px-4 py-3',
        needs && 'border-amber-300 bg-amber-50 dark:border-amber-700 dark:bg-amber-950/30',
        closedCard && 'transition-colors hover:bg-accent/40',
        closedCard && facts?.prominence === 'low' && 'bg-muted/30 shadow-none',
      )}
    >
      <div
        className={cn('flex items-start justify-between gap-3', !isStep && 'cursor-pointer')}
        onClick={isStep ? undefined : (event) => {
          // A control inside the header, such as the chevron or the help, does its own work.
          if ((event.target as HTMLElement).closest('button,a,input,select,textarea,[role="button"]')) return
          onOpenChange(!open)
        }}
      >
        <div className="min-w-0 flex-1">
          <div className={cn('flex items-center gap-x-2 gap-y-0.5', closedCard ? 'items-start' : 'flex-wrap')}>
            <h2 id={`h-${id}`} className={cn('min-w-0', closedCard ? 'text-sm font-medium text-muted-foreground' : 'text-base font-semibold leading-tight')}>
              {title}
            </h2>
            {planTag ? (
              <span className="rounded-full border px-2 py-0.5 text-xs text-muted-foreground">{planTag}</span>
            ) : null}
            {help ? <span className="relative z-10 shrink-0">{help}</span> : null}
            {technicalTerm && showControls ? <p className="text-xs text-muted-foreground">{technicalTerm}</p> : null}
          </div>
          {needs ? <p className="mt-1 text-sm font-medium text-amber-800 dark:text-amber-300">{needs}</p> : null}
          {!showControls && facts ? <ClosedFacts facts={facts} /> : null}
          {!showControls && !facts ? (
            <p className="mt-1 line-clamp-2 text-sm text-muted-foreground" title={summary}>
              {summary}
            </p>
          ) : null}
        </div>
        {!isStep ? (
          <Button
            type="button"
            variant="ghost"
            size="sm"
            className={cn(
              'h-7 w-7 shrink-0 p-0 text-muted-foreground',
              !open && 'after:absolute after:inset-0 after:rounded-xl focus-visible:ring-0 focus-visible:after:ring-2 focus-visible:after:ring-ring',
            )}
            aria-label={(open ? translate('Close %s') : translate('Open %s')).replace('%s', title)}
            aria-expanded={open}
            aria-controls={contentId}
            onClick={() => onOpenChange(!open)}
          >
            <ChevronDown aria-hidden="true" className={cn('!size-4 transition-transform motion-reduce:transition-none', open && 'rotate-180')} />
          </Button>
        ) : null}
      </div>
      {showControls ? (
        <div id={contentId} className="mt-3">
          {children}
        </div>
      ) : null}
    </Card>
  )
}

const HEADLINE_SIZE: Record<SectionFacts['prominence'], string> = {
  high: 'text-lg font-semibold leading-snug',
  medium: 'text-base font-semibold leading-snug',
  low: 'text-base font-normal leading-snug',
}

function ClosedFacts({ facts }: { facts: SectionFacts }): ReactNode {
  return (
    <div className="mt-1" data-closed-facts>
      <p className={cn(HEADLINE_SIZE[facts.prominence], facts.muted && 'font-normal text-muted-foreground')}>{facts.headline}</p>
      {facts.chips.length > 0 ? (
        <ul className="mt-2 flex flex-wrap gap-1.5">
          {facts.chips.map((chip, index) => (
            <li key={`${chip.label ?? ''}${chip.text}${index}`}>
              <EditorChip chip={chip} />
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  )
}

const TONE: Record<NonNullable<SectionChip['tone']>, string> = {
  positive: 'border-green-600/30 bg-green-50 text-green-800 dark:bg-green-950 dark:text-green-300',
  warning: 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200',
}

/** One chip as a closed card draws it: a muted label and its value, or a status in its tone. The summary card's rows use it too. */
export function EditorChip({ chip }: { chip: SectionChip }): ReactNode {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-xs',
        chip.tone ? TONE[chip.tone] : chip.muted ? 'border-dashed text-muted-foreground' : 'bg-background text-foreground',
      )}
    >
      {chip.tone ? <span aria-hidden="true" className="size-1.5 rounded-full bg-current" /> : null}
      {chip.label ? <span className="text-muted-foreground">{chip.label}</span> : null}
      <span className={cn('whitespace-nowrap', !chip.muted && !chip.tone && 'font-medium')}>{chip.text}</span>
    </span>
  )
}
