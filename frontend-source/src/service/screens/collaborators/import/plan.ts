import { supports } from '@core/constants/features'
import type { PlanCheck } from '@service/contexts/platform'

/** Distributors ship with this build and the org's plan has them. */
export function canUseDistributors(planAllows: PlanCheck): boolean {
  return Boolean(supports.distributors) && planAllows('distributors')
}

/** Collaborator groups ship with this build and the org's plan has them. */
export function canUseGroups(planAllows: PlanCheck): boolean {
  return Boolean(supports.collaboratorGroups) && planAllows('collaborator-groups')
}
