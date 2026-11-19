import type { ReactNode } from 'react'
import { Check } from 'lucide-react'
import { Link } from '@service/components/Link'
import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'

export interface EditorStep {
  key: string
  /** The short name shown in the bar, such as "Who earns". */
  label: string
  /** The full name, shown as the step's tooltip. Defaults to `label`. */
  title?: string
  /** Read out as "(optional)" after the name. */
  optional?: boolean
}

export interface EditorStepBarProps {
  /** Accessible name of the nav, such as "Program setup steps" or "Setup steps". */
  label: string
  steps: EditorStep[]
  /** The key of the step on screen. It gets `aria-current="step"`. */
  current: string
  /** Keys of the steps already done. They show a check mark in place of their number and read "(done)". */
  done: string[]
  /**
   * The address of a step. When given, each step is a router link to it, as
   * the onboarding wizard needs. When left out, each step is a button.
   */
  stepHref?: (key: string) => string
  /**
   * Called with a step's key when the person picks one other than the
   * current step. Returning false keeps the person where they are, and for a
   * link it stops the navigation, so a wizard can hold the person on a step
   * with unsaved input.
   */
  onSelect?: (key: string) => boolean | void
  /** Each step's `data-testid` is `{testIdPrefix}-{key}`. Defaults to `editor-step`. The onboarding wizard passes `wizard-step`. */
  testIdPrefix?: string
  /** Shows only the current step's name, and keeps the others for screen readers. For a phone. */
  compact?: boolean
  /**
   * Shows every step as its number or check mark alone, and keeps the names
   * for screen readers and the hover title. The program and distributor
   * wizards name the current step in a line of its own (WizardStepHeading),
   * so a step named as an action is never cut off.
   */
  numbersOnly?: boolean
}

/**
 * The step bar the Cloud onboarding wizard and the program and distributor
 * create wizards share: a nav holding an ordered list of steps, each with a
 * thin bar, a number or a check mark, and the step's short name. A step
 * carries `data-done="true"` or `"false"`. The onboarding wizard's header
 * renders this component in place of its own list, and its tests keep
 * passing unchanged.
 */
export function EditorStepBar({
  label,
  steps,
  current,
  done,
  stepHref,
  onSelect,
  testIdPrefix = 'editor-step',
  compact = false,
  numbersOnly = false,
}: EditorStepBarProps): ReactNode {
  const { translate } = useTranslation()

  return (
    <nav aria-label={label}>
      <ol className="flex gap-1 sm:gap-2">
        {steps.map((step, i) => {
          const isDone = done.includes(step.key)
          const isCurrent = step.key === current
          const common = {
            'aria-current': isCurrent ? ('step' as const) : undefined,
            title: step.title ?? step.label,
            'data-testid': `${testIdPrefix}-${step.key}`,
            'data-done': isDone ? 'true' : 'false',
            className:
              'group flex w-full flex-col gap-1.5 rounded-md text-left text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
          }
          const inner = (
            <>
              <span
                aria-hidden="true"
                className={cn(
                  'h-1.5 w-full rounded-full transition-colors',
                  isDone ? 'bg-primary' : isCurrent ? 'bg-primary/60' : 'bg-muted group-hover:bg-muted-foreground/30',
                )}
              />
              <span className={cn('flex items-center gap-1 truncate', isCurrent ? 'font-medium text-foreground' : 'text-muted-foreground')}>
                {isDone ? <Check className="h-3 w-3 shrink-0" aria-hidden="true" /> : <span aria-hidden="true">{i + 1}</span>}
                <span className={cn(((compact && !isCurrent) || numbersOnly) && 'sr-only')}>
                  {step.label}
                  {step.optional && <span className="sr-only"> ({translate('optional')})</span>}
                </span>
                {isDone && <span className="sr-only"> ({translate('done')})</span>}
              </span>
            </>
          )
          const pick = () => (isCurrent ? true : onSelect?.(step.key) !== false)

          return (
            <li key={step.key} className="min-w-0 flex-1">
              {stepHref ? (
                <Link
                  to={stepHref(step.key)}
                  onClick={(event) => {
                    if (!pick()) event.preventDefault()
                  }}
                  {...common}
                >
                  {inner}
                </Link>
              ) : (
                <button type="button" onClick={pick} {...common}>
                  {inner}
                </button>
              )}
            </li>
          )
        })}
      </ol>
    </nav>
  )
}
