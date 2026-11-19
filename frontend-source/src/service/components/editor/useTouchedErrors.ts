import { useCallback, useState } from 'react'
import type { FocusEvent } from 'react'
import type { ValidationError } from '@service/lib/validation'

/**
 * Decides which field errors a wizard shows. An error shows once its field
 * has lost focus once, or once the person has pressed the button that moves
 * past its step. A wizard that has just opened shows none.
 *
 * `onBlur` goes on an element around a step's controls. A control's `id` is
 * the field name its error carries.
 */
export function useTouchedErrors<Step extends string>() {
  const [touched, setTouched] = useState<ReadonlySet<string>>(new Set())
  const [submitted, setSubmitted] = useState<ReadonlySet<Step>>(new Set())

  const onBlur = useCallback((event: FocusEvent) => {
    const id = (event.target as HTMLElement).id
    if (!id) return
    setTouched((previous) => (previous.has(id) ? previous : new Set(previous).add(id)))
  }, [])

  const submit = useCallback((step: Step) => {
    setSubmitted((previous) => (previous.has(step) ? previous : new Set(previous).add(step)))
  }, [])

  const visible = (errors: ValidationError[], step: Step): ValidationError[] =>
    submitted.has(step) ? errors : errors.filter((error) => touched.has(error.field))

  return { onBlur, submit, visible }
}
