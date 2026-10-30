/**
 * The names merchants know the integrations by. An integration Siren doesn't
 * know by name shows its own id.
 */
const NAMES: Record<string, string> = {
  wc: 'WooCommerce',
  edd: 'Easy Digital Downloads',
  nc: 'North Commerce',
  llms: 'LifterLMS',
  ld: 'LearnDash',
  gf: 'Gravity Forms',
  shopify: 'Shopify',
  stripe: 'Stripe',
  // Products from Stripe's test mode, kept apart from the live ones.
  stripe_test: 'Stripe test mode',
}

/** What marks an integration as a store's test mode, as the server names it. */
const TEST_SUFFIX = '_test'

export function integrationName(integration: string): string {
  return NAMES[integration] ?? integration
}

/** Whether a listing came from a store's test mode, such as Stripe's. */
export function isTestIntegration(integration: string): boolean {
  return integration.length > TEST_SUFFIX.length && integration.endsWith(TEST_SUFFIX)
}

export function knownIntegrations(): [string, string][] {
  return Object.entries(NAMES).sort((a, b) => a[1].localeCompare(b[1]))
}
