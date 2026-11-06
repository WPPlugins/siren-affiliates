import { cn } from '@service/components/lib/utils'
import { TOUR_SAMPLE_NOTICE } from '@service/contexts/tour-sample'

/** The notice above a list of the product tour's example records. */
export function TourSampleBanner({ className }: { className?: string }) {
  return (
    <div
      role="note"
      data-tour="sample-banner"
      className={cn('flex items-center gap-2 bg-primary/10 px-4 py-2 text-sm text-foreground', className)}
    >
      <TourSampleBadge />
      <span>{TOUR_SAMPLE_NOTICE}</span>
    </div>
  )
}

/** Marks one example record. */
export function TourSampleBadge() {
  return (
    <span className="inline-flex shrink-0 items-center rounded bg-primary/15 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-primary">
      Example
    </span>
  )
}
