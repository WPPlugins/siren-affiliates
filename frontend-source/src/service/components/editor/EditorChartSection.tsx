import { useEffect, useId, useLayoutEffect, useRef, type ReactNode } from 'react'
import { ChevronDown } from 'lucide-react'
import { Button } from '@service/components/ui'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'

/** How long the page follows the opening chart before it leaves the scroll to the person. */
const HOLD_PLACE_MS = 1500

/**
 * What to keep in place when the chart opens by itself: what the person just
 * pressed or typed in, where it sat before the change, or else the focused
 * element where it sits now. A label pressed for a radio stands for the radio,
 * since both move together.
 */
function placeToHold(touched: { element: Element; top: number; at: number } | null): { element: Element; top: number } | null {
  if (touched && touched.element.isConnected && performance.now() - touched.at < HOLD_PLACE_MS) return { element: touched.element, top: touched.top }
  const focused = document.activeElement
  if (focused && focused !== document.body) return { element: focused, top: focused.getBoundingClientRect().top }

  return null
}

export interface EditorChartSectionProps {
  /** The section's name, such as "How this distributor works". */
  label: string
  /** The toggle's words while closed, such as "Show how this distributor works". */
  showLabel: string
  /** The toggle's words while open. "Hide the chart" unless the section holds something else, such as "Hide what this does". */
  hideLabel?: string
  /** Whether the section is open, from `useChartSectionOpen`. */
  open: boolean
  /** Called with the person's choice when they select the toggle. */
  onOpenChange: (open: boolean) => void
  /** Controls that stay in the header row while the section is closed. */
  actions?: ReactNode
  /** The product tour spot the section carries, as `data-tour`. */
  tourSpot?: string
  /**
   * What the record still needs, as a key such as the missing requirements'
   * keys joined. Each time it changes and is not empty, `onReveal` runs, so
   * the chart's highlighted steps show. An empty key changes nothing, so the
   * section stays as the person left it.
   */
  revealFor?: string
  /** Opens the section without remembering it, from `useChartSectionOpen`. */
  onReveal?: () => void
  /** The flowchart, rendered only while open. */
  children: ReactNode
}

/**
 * An editor's flowchart under a one-row toggle that opens and closes it. The
 * edit screens start it closed and the create wizards open, and each screen
 * remembers the person's choice in this browser through `useChartSectionOpen`.
 * An edit screen passes `revealFor`, so the chart opens whenever a chart step
 * needs an answer, since the chart is where that answer shows. When it opens
 * by itself, the page moves by the chart's height while the chart lays itself
 * out, so the control the person is using stays where it was.
 */
export function EditorChartSection({ label, showLabel, hideLabel, open, onOpenChange, actions, tourSpot, revealFor, onReveal, children }: EditorChartSectionProps): ReactNode {
  const { translate } = useTranslation()
  const id = useId()

  const wasOpen = useRef(open)
  wasOpen.current = open
  // Where the focused field sat before the section opened by itself, so it can stay there.
  const anchor = useRef<{ element: Element; top: number } | null>(null)
  const contentRef = useRef<HTMLDivElement>(null)

  // Where the control the person last pressed or typed in sat before the change it made, since the
  // same change can grow the page above it, such as a summary row, before the chart opens.
  const touched = useRef<{ element: Element; top: number; at: number } | null>(null)
  useEffect(() => {
    if (open || !onReveal) return
    const note = (event: Event) => {
      const target = event.target instanceof Element ? event.target : null
      const element = target?.closest('input, select, textarea, button, [role="radio"], [role="checkbox"]') ?? target
      if (element) touched.current = { element, top: element.getBoundingClientRect().top, at: performance.now() }
    }
    window.addEventListener('pointerdown', note, true)
    window.addEventListener('keydown', note, true)
    return () => {
      window.removeEventListener('pointerdown', note, true)
      window.removeEventListener('keydown', note, true)
    }
  }, [open, onReveal])

  // A step that needs an answer shows on the chart, so a closed chart opens for it and stays open after.
  useEffect(() => {
    if (!revealFor) return
    if (!wasOpen.current) anchor.current = placeToHold(touched.current)
    onReveal?.()
  }, [revealFor, onReveal])

  // The chart opens above the form, so move the page by its height and the person keeps their place.
  // The flowchart lays itself out after it mounts and keeps growing for a moment, so the page follows
  // each change in the section's size until the person scrolls, touches, types elsewhere, or
  // HOLD_PLACE_MS passes.
  useLayoutEffect(() => {
    const held = anchor.current
    if (!open || !held) return
    anchor.current = null

    const hold = () => {
      if (!held.element.isConnected) return
      const shift = held.element.getBoundingClientRect().top - held.top
      if (shift !== 0) window.scrollBy(0, shift)
    }
    hold()

    const content = contentRef.current
    if (!content || typeof ResizeObserver === 'undefined') return
    const observer = new ResizeObserver(hold)
    observer.observe(content)
    const release = (event: Event) => {
      if (event.type === 'keydown' && event.target instanceof Node && held.element.contains(event.target)) return
      stop()
    }
    const timer = window.setTimeout(() => stop(), HOLD_PLACE_MS)
    const events = ['wheel', 'touchstart', 'keydown'] as const
    for (const type of events) window.addEventListener(type, release, { passive: true, capture: true })
    function stop() {
      observer.disconnect()
      window.clearTimeout(timer)
      for (const type of events) window.removeEventListener(type, release, { capture: true })
    }

    return stop
  }, [open])

  return (
    <section aria-label={label} data-tour={tourSpot} className="space-y-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <Button
          type="button"
          variant="ghost"
          size="sm"
          className="-ml-2 h-8 gap-1.5 px-2 text-muted-foreground"
          aria-expanded={open}
          aria-controls={id}
          onClick={() => onOpenChange(!open)}
        >
          <ChevronDown aria-hidden="true" className={cn('!size-4 transition-transform motion-reduce:transition-none', open && 'rotate-180')} />
          {open ? (hideLabel ?? translate('Hide the chart')) : showLabel}
        </Button>
        {actions}
      </div>
      {open ? (
        <div id={id} ref={contentRef}>
          {children}
        </div>
      ) : null}
    </section>
  )
}
