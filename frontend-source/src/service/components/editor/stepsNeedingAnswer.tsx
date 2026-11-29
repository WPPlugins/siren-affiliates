import { useState, type ReactNode } from 'react'
import { fill, useTranslation } from '@service/i18n'
import type { FormRequirement } from '@service/utils/form-requirements'

/**
 * How many steps still need an answer. Requirements that land on the same
 * chart step or the same card are one step, since the screen highlights one.
 */
export function stepsNeedingAnswer(missing: FormRequirement[]): number {
  return new Set(missing.map((requirement) => requirement.step ?? requirement.targetId ?? requirement.key)).size
}

/** The prompt a card wears in its header: the first requirement it holds that no chart step shows. */
export function cardPrompt(missing: FormRequirement[], sectionKey: string): string | undefined {
  return missing.find((requirement) => !requirement.step && requirement.targetId === `sec-${sectionKey}`)?.message
}

const FOCUS_IN_CARD = 'input:not([type="hidden"]),select,textarea,button,[role="checkbox"],[role="radio"],[role="combobox"],[role="switch"]'

/** The first field in a card's open content. */
function firstField(card: HTMLElement): HTMLElement | null {
  return card.querySelector<HTMLElement>(FOCUS_IN_CARD.split(',').map((selector) => `[id^="c-"] ${selector}`).join(','))
}

/** Brings a card into view and puts focus on its first field, once the card is open. */
export function revealSection(sectionId: string): void {
  const card = document.getElementById(sectionId)
  if (!card) return

  card.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
  firstField(card)?.focus({ preventScroll: true })
}

/**
 * Scrolls to the first step that needs an answer and focuses it. A marked chart
 * step comes first wherever the chart sits on the page, so a wizard that draws
 * the chart under the step still goes to it. A requirement with no chart step
 * goes to its amber card header, or its row on Review.
 */
function focusFirstNeed(): void {
  const first = document.querySelector<HTMLElement>('[data-node][data-needs="true"]') ?? document.querySelector<HTMLElement>('[data-needs="true"]')
  if (!first) return

  first.scrollIntoView?.({ behavior: 'smooth', block: 'center' })
  // A chart step has its select button. A card has its chevron, or in a wizard its first field. A review row has its Change button.
  // A card whose only control is a link, such as "Create a program", focuses the link.
  const control = first.matches('[data-node]')
    ? first.querySelector<HTMLElement>('button')
    : (first.querySelector<HTMLElement>('button[aria-controls="c-' + first.id.replace(/^sec-/, '') + '"]') ?? firstField(first) ?? first.querySelector<HTMLElement>('button') ?? first.querySelector<HTMLElement>('a[href]'))
  control?.focus({ preventScroll: true })
}

/**
 * What a save button does while something is missing. It stays pressable, so a
 * press can take the person to the first highlighted step. A polite live region
 * then says how many steps still need an answer, and keeps the count as they fix them.
 * Call it above any early return, then hand it the missing requirements as they stand.
 */
export function useStepsNeedingAnswer() {
  const { translatePlural } = useTranslation()
  const [pressed, setPressed] = useState(false)

  return {
    /** Whether a save press has found something missing, so a field may show an error it held back until then. */
    pressed,
    /** Call from the save press. Returns true when something is missing, after taking the person to it. */
    press: (missing: FormRequirement[]): boolean => {
      if (missing.length === 0) return false
      setPressed(true)
      focusFirstNeed()

      return true
    },
    /** The live region's text: empty until a save is pressed and while nothing is missing. */
    message: (missing: FormRequirement[]): string => {
      const count = stepsNeedingAnswer(missing)

      return pressed && count > 0 ? fill(translatePlural('{count} step still needs an answer.', '{count} steps still need an answer.', count), { count }) : ''
    },
  }
}

/** The live region that says how many steps still need an answer. It has no text until a save is pressed. */
export function StepsNeedingAnswer({ message }: { message: string }): ReactNode {
  return (
    <p role="status" aria-live="polite" data-testid="steps-needing-answer" className="text-sm font-medium text-amber-800 empty:hidden dark:text-amber-300">
      {message}
    </p>
  )
}
