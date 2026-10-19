/**
 * Siren Cloud's plan ladder, and how the catalog's WordPress tiers map onto it.
 *
 * Beacon tags recipes, add-ons, and integration capabilities with the
 * WordPress tiers: Lite, Essentials, Plus, and Pro. Siren Cloud sells
 * Essentials, Plus, and Pro (plus Full-Service, which includes everything in
 * Pro). It has no Lite or free plan, and everything Lite covers is in Cloud
 * Essentials. The entitlement service reports the org's plan as one of the
 * tier tokens below, which `GET /auth/me` passes through in `capabilities`.
 *
 * Every Cloud org has at least Essentials, so a badge naming Essentials tells a
 * Cloud user nothing. Cloud badges only name Plus and Pro.
 *
 * @see https://www.sirenaffiliates.com/pricing/cloud
 * @see lib/Users/Service/Services/CapabilityService.php for the server's ladder.
 */

export type CloudPlan = 'essentials' | 'plus' | 'pro'

/** Lowest to highest, matching the server's tier order. */
export const CLOUD_PLAN_ORDER: CloudPlan[] = ['essentials', 'plus', 'pro']

export const CLOUD_PLAN_LABELS: Record<CloudPlan, string> = {
  essentials: 'Essentials',
  plus: 'Plus',
  pro: 'Pro',
}

/**
 * The Cloud plan that covers a catalog tier. Lite maps to Essentials. An
 * unknown tier gives null.
 */
export function cloudPlanFor(tier: string | undefined | null): CloudPlan | null {
  if (tier === 'lite') return 'essentials'
  return CLOUD_PLAN_ORDER.includes(tier as CloudPlan) ? (tier as CloudPlan) : null
}

/** The Cloud plan's name, such as "Plus", or null for an unknown tier. */
export function cloudPlanLabel(tier: string | undefined | null): string | null {
  const plan = cloudPlanFor(tier)
  return plan ? CLOUD_PLAN_LABELS[plan] : null
}

/**
 * The badge a Cloud screen shows for a catalog tier: the plan's name when it
 * is above Essentials, otherwise null, because every Cloud plan includes it.
 */
export function cloudPlanBadge(tier: string | undefined | null): string | null {
  const plan = cloudPlanFor(tier)
  return plan && plan !== 'essentials' ? CLOUD_PLAN_LABELS[plan] : null
}

/**
 * The org's Cloud plan, read from the entitlement tokens `GET /auth/me`
 * reports. The highest tier token wins. Undefined when no tier token is
 * present, for example in a session with no entitlement authority.
 */
export function cloudPlanFromCapabilities(capabilities: readonly string[]): CloudPlan | undefined {
  for (let i = CLOUD_PLAN_ORDER.length - 1; i >= 0; i--) {
    if (capabilities.includes(CLOUD_PLAN_ORDER[i])) return CLOUD_PLAN_ORDER[i]
  }
  return undefined
}
