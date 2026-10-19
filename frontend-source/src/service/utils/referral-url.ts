import type { ReferralConfig } from '@core/types/collaborator-dashboard'

/**
 * Builds a referral link: the given page with the collaborator's code added as the
 * referral query parameter. A page typed without a protocol gets https. Returns null
 * when the page is blank or is not a URL.
 */
export function buildReferralUrl(pageUrl: string, config: ReferralConfig): string | null {
  const trimmed = pageUrl.trim()

  if (!trimmed || !config.trackingId) {
    return null
  }

  try {
    const url = new URL(/^https?:\/\//i.test(trimmed) ? trimmed : 'https://' + trimmed)

    url.searchParams.set(config.urlReference, config.trackingId)

    return url.toString()
  } catch {
    return null
  }
}
