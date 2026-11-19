import { useId, useState, type ReactNode } from 'react'
import { docsSlugFor, type HelpTopic } from '@service/components/help'
import type { WizardStepDoc } from '@service/components/help/wizard-step-docs'
import { usePlatform } from '@service/contexts/platform'
import { fill, useTranslation } from '@service/i18n'
import { cn } from '@service/components/lib/utils'

/**
 * The line under a create wizard's step bar that names the step on screen as
 * an action, under "Step {number} of {total}". The bar itself shows numbers,
 * so a long name such as "Choose engagement types" never gets cut off.
 */
export function WizardStepHeading({ number, total, label }: { number: number; total: number; label: string }): ReactNode {
  const { translate } = useTranslation()

  return (
    <div className="space-y-0.5" data-testid="wizard-current-step">
      <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{fill(translate('Step {number} of {total}'), { number, total })}</p>
      <p className="text-lg font-semibold leading-tight">{label}</p>
    </div>
  )
}

/**
 * The line under a wizard's step heading that says what the step on screen
 * does, from the step docs module (`wizard-step-docs.ts`), with "Learn more"
 * inline. The step heading already names the step, so the doc heading is the
 * line's accessible name and not shown. A phone shows two lines and a
 * "Read more" button for the rest. "Learn more" opens the step's help
 * article in the help drawer, on a platform that has one.
 */
export function StepExplainerCard({ doc, onLearnMore }: { doc: WizardStepDoc; onLearnMore: (topic: HelpTopic) => void }): ReactNode {
  const { translate } = useTranslation()
  const { isWordPress } = usePlatform()
  const learnMore = doc.learnMore && docsSlugFor(doc.learnMore, isWordPress) !== null ? doc.learnMore : null
  // A phone shows two lines, with the rest behind "Read more", so the step's first field stays on the first screen.
  const [expanded, setExpanded] = useState(false)
  const id = useId()

  return (
    <div data-testid="wizard-step-explainer" className="max-w-3xl">
      <p id={id} aria-label={doc.heading} className={cn('text-sm text-muted-foreground', !expanded && 'max-sm:line-clamp-2')}>
        <span>{doc.sentences.join(' ')}</span>
        {learnMore && (
          <>
            {' '}
            <button type="button" className="font-medium text-primary hover:underline" onClick={() => onLearnMore(learnMore)}>
              {translate('Learn more')}
            </button>
          </>
        )}
      </p>
      <button
        type="button"
        className="text-sm font-medium text-primary hover:underline sm:hidden"
        aria-expanded={expanded}
        aria-controls={id}
        onClick={() => setExpanded((open) => !open)}
      >
        {expanded ? translate('Show less') : translate('Read more')}
      </button>
    </div>
  )
}

/**
 * A create wizard's one column: the step on screen, then the record's
 * flowchart, drawn from the unsaved values.
 */
export function WizardColumns({ step, aside, asideLabel }: { step: ReactNode; aside: ReactNode; asideLabel: string }): ReactNode {
  return (
    <div className="flex flex-col gap-4">
      <div className="w-full min-w-0 space-y-4">{step}</div>
      <aside aria-label={asideLabel} className="w-full min-w-0 space-y-3">
        {aside}
      </aside>
    </div>
  )
}
