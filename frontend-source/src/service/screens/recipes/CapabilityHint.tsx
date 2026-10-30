import { Link } from 'react-router-dom'
import type { Capability } from '@service/api/catalog'
import { useTranslation } from '@service/i18n'
import { usePlatform } from '@service/contexts/platform'

/**
 * What to do about each missing capability, with `{link}` where the link to
 * the place that fixes it goes. Siren Cloud points at Integrations. WordPress
 * has no Integrations screen, so it points at Plugins, where the merchant
 * activates the plugin that provides the capability.
 */
const CLOUD_HINTS: Record<Capability, string> = {
  checkout: 'Needs checkout: connect a store that takes payments, such as Stripe, Shopify or WooCommerce, under {link}.',
  subscription: 'Needs subscriptions: connect a store that sells subscriptions, such as Stripe or WooCommerce Subscriptions, under {link}.',
  course: 'Needs courses: connect a WordPress site that runs a course plugin, such as LifterLMS or LearnDash, under {link}.',
  // Connected WordPress sites send their Gravity Forms and Ninja Forms entries to Siren Cloud.
  form: 'Needs forms: connect a WordPress site that runs a form plugin, such as Gravity Forms or Ninja Forms, under {link}.',
}

const WORDPRESS_HINTS: Record<Capability, string> = {
  checkout: 'Needs checkout: activate a store plugin that takes payments, such as WooCommerce, Easy Digital Downloads or North Commerce, under {link}.',
  subscription: 'Needs subscriptions: activate a plugin that sells subscriptions, such as WooCommerce Subscriptions, under {link}.',
  course: 'Needs courses: activate a course plugin, such as LifterLMS or LearnDash, under {link}.',
  form: 'Needs forms: activate a form plugin, such as Gravity Forms or Ninja Forms, under {link}.',
}

/**
 * One line that names a capability the store lacks and says how to get it,
 * with a link to the screen where the merchant does that.
 */
export function CapabilityHint({ capability, className }: { capability: Capability; className?: string }) {
  const { translate } = useTranslation()
  const { isWordPress } = usePlatform()
  const template = translate((isWordPress ? WORDPRESS_HINTS : CLOUD_HINTS)[capability] ?? '')
  const [before, after = ''] = template.split('{link}')
  // The hint can sit inside a clickable card. Following the link must not
  // also open the recipe.
  const stop = (e: React.MouseEvent | React.KeyboardEvent) => e.stopPropagation()
  const linkClass = 'font-medium text-primary underline-offset-2 hover:underline'

  return (
    <span className={className} data-testid="capability-hint">
      {before}
      {isWordPress ? (
        <a href="plugins.php" className={linkClass} onClick={stop} onKeyDown={stop}>
          {translate('Plugins')}
        </a>
      ) : (
        <Link to="/settings/integrations" className={linkClass} onClick={stop} onKeyDown={stop}>
          {translate('Integrations')}
        </Link>
      )}
      {after}
    </span>
  )
}
