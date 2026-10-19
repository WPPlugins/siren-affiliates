/**
 * Platform-aware recipe copy.
 *
 * The recipe catalog is written once, for the WordPress plugin, and served to
 * every platform. On the hosted app a line such as "inside your WordPress
 * admin" is wrong: there is no WordPress admin, and stores connect to Siren
 * from outside. These rules reword the WordPress framing for any platform that
 * is not WordPress, and leave WordPress installs with the catalog as written.
 *
 * Integration names (WooCommerce, LearnDash, and so on) stay. A hosted store
 * still connects to them.
 *
 * The catalog also prices recipes against the WordPress tiers. Siren Cloud has
 * no Lite plan, so the "Starting point" line ("Start free with Siren Lite") is
 * rewritten from the recipe's tier, and passing mentions of Lite are dropped.
 */
import { cloudPlanFor } from '@service/lib/cloudPlans'

/** Keys whose values are identifiers, links, or payload data, never prose. */
const NON_PROSE_KEYS = new Set([
  'payload', 'slug', 'url', 'installUrl', 'href', 'id', 'key', 'path', 'tags', 'integrations',
  'audiences', 'requiredFeatures', 'type', 'goal', 'difficulty', 'tier', 'fits', 'requiredPlan',
])

/** Words after "WordPress" that mean it is a noun in a list, not a describing word. */
const NOT_A_DESCRIBING_WORD = '(?!and\\b|or\\b|itself\\b|is\\b|to\\b|with\\b|through\\b|admin\\b)'

const RULES: Array<[RegExp, string | ((...m: string[]) => string)]> = [
  // "inside the same WordPress admin your store already runs on" -> "in Siren"
  [/\b(?:inside|in) (?:your|the same|the) WordPress admin(?: your store already runs on)?/g, 'in Siren'],
  [/\b(?:your|the same|the) WordPress admin\b/g, 'Siren'],
  [/\bWordPress admin\b/g, 'Siren'],
  // "software built into WordPress" -> "software"
  [/ built into WordPress(?=[.,;:!?)*]|$)/g, ''],
  // "on WordPress and WooCommerce" -> "on WooCommerce"
  [/\b(on|for|in) WordPress and /g, '$1 '],
  // "rebuilt for WordPress", "a platform on WordPress"
  [/ (?:on|for) WordPress(?=[.,;:!?)*]|$)/g, ''],
  // "a WordPress install you own" -> "an install you own"
  [/\b([Aa]) WordPress(?:'s)? (?=[aeiou])/g, '$1n '],
  // "A standard WordPress affiliate program" -> "A standard affiliate program"
  [new RegExp(`(^|[.!?] |\\*\\*)WordPress(?:'s)? ${NOT_A_DESCRIBING_WORD}([a-z])`, 'g'), (_m, lead, first) => lead + first.toUpperCase()],
  [new RegExp(`\\bWordPress(?:'s)? ${NOT_A_DESCRIBING_WORD}(?=[a-z])`, 'g'), ''],
]

/** WordPress plan mentions with no Siren Cloud counterpart. */
const PLAN_RULES: Array<[RegExp, string]> = [
  // "on any plan, including Lite, and Essentials adds" -> "on any plan, and Essentials adds"
  [/, including Lite(?=[,.])/g, ''],
]

/** Reword WordPress framing in one piece of catalog prose. */
export function neutralizeRecipeText(text: string): string {
  let out = text
  if (out.includes('WordPress')) {
    out = RULES.reduce((acc, [pattern, replacement]) => acc.replace(pattern, replacement as string), out)
  }
  if (out.includes('Lite')) {
    out = PLAN_RULES.reduce((acc, [pattern, replacement]) => acc.replace(pattern, replacement), out)
  }
  return out
}

/**
 * The "Starting point" line for a recipe in Siren Cloud, from the plan that
 * covers its tier. Full-Service includes everything in Pro, so the higher
 * plans read "from ... up".
 */
export function cloudStartingPoint(tier: string | undefined): string {
  switch (cloudPlanFor(tier)) {
    case 'plus':
      return 'Included from the Siren Cloud Plus plan up.'
    case 'pro':
      return 'Included from the Siren Cloud Pro plan up.'
    default:
      return 'Included on every Siren Cloud plan.'
  }
}

function recipeTier(recipe: Record<string, unknown>): string | undefined {
  const tier = recipe.tier
  if (typeof tier === 'string') return tier
  if (tier && typeof tier === 'object' && typeof (tier as { tier?: unknown }).tier === 'string') {
    return (tier as { tier: string }).tier
  }
  return undefined
}

/** Replace the catalog's WordPress pricing line with the Siren Cloud one. */
function withCloudStartingPoint<T extends object>(recipe: T): T {
  const record = recipe as Record<string, unknown>
  const program = record.program as { snapshot?: { startingPoint?: unknown } } | undefined
  if (!program?.snapshot || typeof program.snapshot.startingPoint !== 'string') return recipe
  return {
    ...recipe,
    program: {
      ...program,
      snapshot: { ...program.snapshot, startingPoint: cloudStartingPoint(recipeTier(record)) },
    },
  }
}

function neutralizeValue(value: unknown): unknown {
  if (typeof value === 'string') return neutralizeRecipeText(value)
  if (Array.isArray(value)) return value.map(neutralizeValue)
  if (value && typeof value === 'object') {
    return Object.fromEntries(
      Object.entries(value).map(([key, inner]) => [key, NON_PROSE_KEYS.has(key) ? inner : neutralizeValue(inner)])
    )
  }
  return value
}

/**
 * Return the recipe with its prose reworded for the platform it is shown on.
 * On WordPress the recipe comes back untouched.
 */
export function recipeCopyForPlatform<T extends object>(recipe: T, isWordPress: boolean): T {
  return isWordPress ? recipe : withCloudStartingPoint(neutralizeValue(recipe) as T)
}
