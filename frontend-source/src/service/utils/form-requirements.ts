/** One thing a form still needs before it can be saved. */
export interface FormRequirement {
  /** Stable key, also used in tests. */
  key: string
  /** What to do, as a short prompt: "Enter a name". A card without a chart step wears it in its header. */
  message: string
  /** The id of the section card that holds the field that fixes it, such as `sec-basics`. */
  targetId?: string
  /** The flowchart step the requirement shows on, such as `engagements`. The step draws its own prompt. */
  step?: string
}

/**
 * Builds the list of unmet requirements from `[met, requirement]` pairs, in
 * the order the form lays its fields out.
 */
export function unmetRequirements(checks: Array<[boolean, FormRequirement]>): FormRequirement[] {
  return checks.filter(([met]) => !met).map(([, requirement]) => requirement)
}
