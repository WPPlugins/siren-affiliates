/** One thing a form still needs before it can be saved. */
export interface FormRequirement {
  /** Stable key, also used in tests. */
  key: string
  /** What to do, as a full sentence: "Enter a name." */
  message: string
  /** The id of the field or section that fixes it. Pressing the item goes there. */
  targetId?: string
}

/**
 * Builds the list of unmet requirements from `[met, requirement]` pairs, in
 * the order the form lays its fields out.
 */
export function unmetRequirements(checks: Array<[boolean, FormRequirement]>): FormRequirement[] {
  return checks.filter(([met]) => !met).map(([, requirement]) => requirement)
}
