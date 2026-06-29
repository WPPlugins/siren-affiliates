/**
 * Edition-aware upgrade link for when a recipe add-on needs a higher plan than
 * the install has. WordPress installs go to the self-hosted pricing page, SaaS
 * (cloud) to the cloud pricing page, both tagged for attribution.
 */
const SITE_URL = 'https://www.sirenaffiliates.com'

export function upgradeUrl(isWordPress: boolean, tierKey: string): string {
  const path = isWordPress ? '/pricing/wordpress' : '/pricing/cloud'
  const params = new URLSearchParams({
    utm_source: isWordPress ? 'siren-wordpress' : 'siren-cloud',
    utm_medium: 'recipe-addon',
    utm_campaign: 'plan-upgrade',
    utm_content: tierKey,
  })
  return `${SITE_URL}${path}?${params.toString()}`
}
