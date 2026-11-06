import type { PlanCheck } from '@service/contexts/platform'

/** The plan capability that lets products have owners. Siren Cloud's PRODUCT_OWNERSHIP_CAPABILITY. */
export const PRODUCT_OWNERSHIP = 'product-ownership'

/** Whether the org's plan lets a product have owners. */
export function canSetOwners(planAllows: PlanCheck): boolean {
  return planAllows(PRODUCT_OWNERSHIP)
}
