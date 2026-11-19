/**
 * Calculation strategy descriptor returned by the registry endpoints
 * `/engagements/calculations` and `/distributors/calculations`.
 *
 * Each option carries the args the strategy requires so the program /
 * distributor edit picker can render the right per-arg inputs.
 */
export interface CalculationStrategyOption {
  id: string
  name: string
  description?: string
  requiredArgs: string[]
  /**
   * Walker-step capability ids this calc requires. Empty / undefined
   * means "works against any structure." The program-edit picker
   * filters strategies whose required capabilities aren't a subset of
   * the bound collaborator group's structure's `providedWalkerCapabilities`.
   */
  requiredWalkerCapabilities?: string[]
  /**
   * On a distributor calculation: true when its score is money, whole minor
   * units of the distributor's currency (`ScoresMoney`), such as `saleValue`.
   * Absent reads as a count of points.
   */
  scoresMoney?: boolean
}
