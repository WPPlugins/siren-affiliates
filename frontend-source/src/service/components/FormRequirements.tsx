import { cn } from '@service/components/lib/utils'

import type { FormRequirement } from '@service/utils/form-requirements'

interface FormRequirementsProps {
  /** The id the submit button points at with aria-describedby. */
  id: string
  requirements: FormRequirement[]
  /** The line above the list: "To create this distributor:" */
  intro: string
  className?: string
}

function goTo(targetId: string | undefined) {
  if (!targetId) return

  const target = document.getElementById(targetId)
  if (!target) return

  target.scrollIntoView?.({ behavior: 'smooth', block: 'center' })

  // Focus the field itself, or the first control inside a section.
  const focusable = target.matches('input,select,textarea,button,[tabindex]')
    ? (target as HTMLElement)
    : target.querySelector<HTMLElement>('input,select,textarea,button,[role="checkbox"],[role="radio"]')
  focusable?.focus({ preventScroll: true })
}

/**
 * Says what a form still needs, beside its save button.
 *
 * A save button that is greyed out with no reason given leaves the person
 * hunting for the field they missed. This lists each unmet requirement as a
 * sentence, and pressing one jumps to the field that fixes it. It renders
 * nothing once the form can be saved.
 */
export function FormRequirements({ id, requirements, intro, className }: FormRequirementsProps) {
  if (requirements.length === 0) {
    return null
  }

  return (
    <div
      id={id}
      role="status"
      data-testid="form-requirements"
      className={cn('rounded-md border border-dashed bg-muted/40 px-3 py-2 text-sm', className)}
    >
      <p className="font-medium">{intro}</p>
      <ul className="mt-1 list-disc space-y-0.5 pl-5">
        {requirements.map((requirement) => (
          <li key={requirement.key} data-requirement={requirement.key}>
            {requirement.targetId ? (
              <button
                type="button"
                className="text-left underline decoration-dotted underline-offset-2 hover:text-primary"
                onClick={() => goTo(requirement.targetId)}
              >
                {requirement.message}
              </button>
            ) : (
              requirement.message
            )}
          </li>
        ))}
      </ul>
    </div>
  )
}
