import { expect } from 'vitest'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'

type User = ReturnType<typeof userEvent.setup>

/**
 * Presses a save or Continue button while a step still needs an answer, as a person would.
 * The button reads as an ordinary, working button: full strength and never `aria-disabled`.
 * The press saves nothing. It puts focus on a step marked as needing an answer, and the
 * live region counts what is left.
 */
export async function pressWhileMissing(button: HTMLElement, user: User = userEvent.setup()): Promise<void> {
  expect(button).toBeEnabled()
  expect(button).not.toHaveAttribute('aria-disabled')
  expect(button).not.toHaveClass('opacity-60')

  await user.click(button)

  expect(screen.getByTestId('steps-needing-answer')).toHaveTextContent(/still needs? an answer\./)
  // A test that does not draw the chart has no marked chart step to land on. When a step is
  // drawn and marked, focus is in the first one, as the press promises.
  const first = document.querySelector('[data-node][data-needs="true"]') ?? document.querySelector('[data-needs="true"]')
  if (first) expect(first.contains(document.activeElement)).toBe(true)
}

/** Nothing on the screen still needs an answer, so a press of the button saves. */
export function expectNothingMissing(button: HTMLElement): void {
  expect(button).toBeEnabled()
  expect(button).not.toHaveAttribute('aria-disabled')
  expect(document.querySelector('[data-needs="true"]')).toBeNull()
}
