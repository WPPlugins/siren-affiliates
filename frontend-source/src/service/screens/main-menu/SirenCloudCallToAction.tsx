import type { ReactNode } from 'react'
import { Cloud, ExternalLink } from 'lucide-react'
import { Button, Card, CardContent, CardHeader, CardTitle } from '@service/components/ui'
import { useTranslation } from '@service/i18n'

/**
 * The editions' Siren Cloud screen: what Siren Cloud does, and how to switch.
 *
 * It explains and links, and nothing more. It never connects the site, never
 * sends anything to Siren Cloud, and installs nothing, as WordPress.org's
 * rules ask of a plugin that points to a paid service. The links lead to
 * Siren Cloud's Integrations screen, through its sign-in, where "Get the
 * connector" lives, and to its sign-up, which opens the sign-in page while
 * Siren Cloud's sign-up is off.
 * The connector does the move.
 *
 * Every Siren Cloud plan starts at Essentials, so Lite lists the features
 * that need a paid edition on WordPress ({@link SirenCloudFeaturesGained}).
 * A paid edition already has them, so it says which Siren Cloud plans carry
 * its own features instead ({@link SirenCloudFeaturesKept}). The main menu
 * picks one by the edition's feature flags at build time, so each build
 * ships only its own wording.
 */
export function SirenCloudCallToAction({
  features,
  signInUrl,
  signUpUrl,
}: {
  /** What the edition gains or keeps on Siren Cloud. */
  features: ReactNode
  /** Siren Cloud's sign-in, which leads to "Get the connector". */
  signInUrl?: string
  /** Siren Cloud's sign-up page. */
  signUpUrl?: string
}) {
  const { translate } = useTranslation()

  return (
    <div className="max-w-3xl space-y-6" data-testid="siren-cloud-call-to-action">
      <Card>
        <CardHeader className="flex flex-row items-center gap-2 space-y-0">
          <Cloud className="h-5 w-5 text-muted-foreground" aria-hidden="true" />
          <CardTitle>{translate('Run Siren on Siren Cloud')}</CardTitle>
        </CardHeader>
        <CardContent className="space-y-6 text-sm">
          <p>
            {translate(
              'Siren Cloud does the commission and payout work for your programs, so your store no longer has to. You manage programs, collaborators and payouts from your Siren Cloud dashboard.'
            )}
          </p>

          {features}

          <section className="space-y-2">
            <h3 className="font-semibold">{translate('How to switch')}</h3>
            <ol className="list-decimal space-y-1 pl-5">
              <li>{translate('Sign in to Siren Cloud, or create an account. An account is all you need to get the connector.')}</li>
              <li>{translate('In Siren Cloud, open Settings, then Integrations, and choose Get the connector.')}</li>
              <li>
                {translate(
                  'Install the connector on this site. It moves your programs, collaborators and history to Siren Cloud, then takes over from this plugin. The move starts a free Pro trial.'
                )}
              </li>
            </ol>
          </section>

          <div className="flex flex-wrap gap-3">
            {signInUrl ? (
              <Button asChild>
                <a href={signInUrl} target="_blank" rel="noopener noreferrer">
                  {translate('Sign in to Siren Cloud')}
                  <ExternalLink className="h-4 w-4" aria-hidden="true" />
                </a>
              </Button>
            ) : null}
            {signUpUrl ? (
              <Button asChild variant="outline">
                <a href={signUpUrl} target="_blank" rel="noopener noreferrer">
                  {translate('Create an account')}
                  <ExternalLink className="h-4 w-4" aria-hidden="true" />
                </a>
              </Button>
            ) : null}
          </div>

          <p className="text-xs text-muted-foreground">
            {translate('Until you install the connector, this plugin keeps working as it does now and sends nothing to Siren Cloud.')}
          </p>
        </CardContent>
      </Card>
    </div>
  )
}

/**
 * What Lite gains on Siren Cloud: the features that need a paid edition on
 * WordPress and come with every Siren Cloud plan.
 */
export function SirenCloudFeaturesGained() {
  const { translate } = useTranslation()

  const gained = [
    translate('Lead and renewal commissions'),
    translate('Commissions per lead and per product'),
    translate('Pooled commissions'),
    translate('Content and product triggers'),
    translate('Automatic payouts in store credit'),
    translate('The collaborator portal'),
    translate('Program groups and distributors'),
  ]

  return (
    <section className="space-y-2" data-testid="features-gained">
      <h3 className="font-semibold">{translate('Included with every Siren Cloud plan')}</h3>
      <p className="text-muted-foreground">
        {translate(
          'Every Siren Cloud plan starts at Essentials, so you get these features without buying a paid edition. On WordPress they need Siren Essentials or higher.'
        )}
      </p>
      <ul className="list-disc space-y-1 pl-5" aria-label={translate('Included with every Siren Cloud plan')}>
        {gained.map((feature) => (
          <li key={feature}>{feature}</li>
        ))}
      </ul>
    </section>
  )
}

/**
 * What a paid edition keeps on Siren Cloud: which plans carry its features.
 */
export function SirenCloudFeaturesKept({ edition }: { edition: 'essentials' | 'plus' | 'pro' }) {
  const { translate } = useTranslation()

  const wording = {
    essentials: translate('Every Siren Cloud plan starts at Essentials, so your Essentials features come with any plan.'),
    plus: translate('Your Plus features come with the Plus and Pro plans on Siren Cloud.'),
    pro: translate('Your Pro features come with the Pro plan on Siren Cloud.'),
  }

  return <p data-testid="features-kept">{wording[edition]}</p>
}
