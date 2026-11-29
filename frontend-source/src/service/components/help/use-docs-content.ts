import { useState, useEffect } from 'react'
import { docsApi, type DocumentationContent } from '@service/api/docs'
import { usePlatform } from '@service/contexts/platform'

interface DocsContent {
  slug: string | null
  title: string
  markdown: string
  excerpt?: string
  updatedAt?: string
  videoEmbedHtml?: string
  isLoading: boolean
  error: string | null
}

/**
 * Mapping from help topics to documentation slugs on sirenaffiliates.com.
 *
 * Slugs correspond to content paths under /documentation/ on the Astro site.
 * For example, 'general/what-is-a-collaborator' resolves to
 * https://sirenaffiliates.com/api/content-md?path=/documentation/general/what-is-a-collaborator
 */
export const docsSlugMap: Record<string, string> = {
  // Core Concepts
  'what-is-collaborator': 'general/what-is-a-collaborator',
  'what-is-program': 'general/what-are-programs',
  'what-is-engagement': 'general/what-is-an-engagement',
  'what-is-conversion': 'general/what-is-a-conversion',
  'what-is-obligation': 'general/what-are-obligations',
  'what-is-transaction': 'general/what-are-transactions',
  'what-is-fulfillment': 'general/what-is-a-fulfillment',
  'what-is-distributor': 'general/what-are-distributors',
  'what-is-payout': 'getting-started/how-to-pay-collaborators',

  // Attribution Models
  'attribution-models-detail': 'program-structures/shared-engagement-pool',
  'attribution-model': 'program-structures/shared-engagement-pool',
  'newest-engagement-wins': 'program-group-structures/newest-engagement-wins',
  'oldest-engagement-wins': 'program-group-structures/oldest-engagement-wins',
  'every-engagement-wins': 'program-structures/shared-engagement-pool',
  'evenly-shared-pool': 'program-structures/shared-engagement-pool',
  'performance-shared-pool': 'program-structures/performance-weighted-pool',
  'top-score-wins': 'program-structures/top-score-wins',

  // Incentive Structure
  'incentive-structure-detail': 'incentive-structures/percentage-of-transaction',
  'incentive-structure': 'incentive-structures/percentage-of-transaction',
  'incentive-percentage': 'incentive-structures/percentage-of-transaction',
  'incentive-fixed-per-transaction': 'incentive-structures/fixed-per-transaction',
  'incentive-fixed-per-product': 'incentive-structures/fixed-per-product',
  'incentive-fixed-per-lead': 'getting-started/create-a-program-in-siren',

  // Commission Calculation
  'commission-calculation': 'getting-started/create-a-program-in-siren',
  'account-for-discounts': 'getting-started/create-a-program-in-siren',
  'account-for-fees': 'getting-started/create-a-program-in-siren',
  'account-for-shipping': 'getting-started/create-a-program-in-siren',
  'account-for-taxes': 'getting-started/create-a-program-in-siren',
  'commission-on-products': 'getting-started/create-a-program-in-siren',
  'line-item-filters': 'getting-started/create-a-program-in-siren',
  'filter-by-category': 'getting-started/create-a-program-in-siren',
  'filter-by-sku': 'getting-started/create-a-program-in-siren',
  'filter-by-type': 'getting-started/create-a-program-in-siren',
  'filter-collaborator-owned': 'getting-started/create-a-program-in-siren',

  // Engagement Types
  'engagement-types-detail': 'general/what-is-an-engagement',
  'engagement-weight': 'general/what-is-an-engagement',
  'site-visited': 'general/site-visited',
  'coupon-code-used': 'general/coupon-code-used',
  'blog-post-visited': 'general/blog-post-visited',
  'collaborator-product-sold': 'general/collaborator-product-sold',
  'manual-attribution': 'general/what-is-an-engagement',
  'collaborator-form-submitted': 'getting-started/create-a-program-in-siren',
  'linked-customer-purchase': 'general/what-is-an-engagement',

  // Programs
  'program-groups': 'general/what-are-program-groups',
  'program-groups-detail': 'getting-started/multiple-affiliate-programs-using-sirens-program-groups',
  'expiration-days': 'general/what-is-an-engagement',

  // Collaborators
  'referral-code': 'getting-started/managing-collaborators-affiliates',
  'collaborator-status': 'getting-started/managing-collaborators-affiliates',

  // Distributors
  'distributor-metrics': 'general/what-are-distributors',
  'distributor-metrics-site-visit': 'general/what-are-distributors',
  'distributor-metrics-blog-visit': 'general/what-are-distributors',
  'distributor-metrics-product-sold': 'general/what-are-distributors',
  'distributor-metrics-form-submitted': 'general/what-are-distributors',
  'distributor-metrics-coupon-used': 'general/what-are-distributors',
  'distributor-metrics-awarded-sale': 'general/what-are-distributors',
  'distributor-metrics-program-cascade': 'general/what-are-distributors',
  'distributor-schedule': 'general/what-are-distributors',
  'distributor-schedule-frequency': 'general/what-are-distributors',
  'distributor-amount': 'general/what-are-distributors',
  'distributor-calculation': 'general/what-are-distributors',
  'distributor-calculation-discounts': 'general/what-are-distributors',
  'distributor-calculation-fees': 'general/what-are-distributors',
  'distributor-calculation-products': 'general/what-are-distributors',
  'distributor-calculation-shipping': 'general/what-are-distributors',
  'distributor-calculation-taxes': 'general/what-are-distributors',
  'distributor-pool': 'general/what-are-distributors',
  'distributor-pool-equal': 'general/what-are-distributors',
  'distributor-pool-performance': 'general/what-are-distributors',
  'distributor-pool-top-score': 'general/what-are-distributors',
  'distributor-detail': 'general/what-are-distributors',

  // Engagements
  'engagement-status': 'general/what-is-an-engagement',

  // Conversions
  'conversion-status': 'general/what-is-a-conversion',
  'conversion-type': 'general/what-is-a-conversion',

  // Obligations
  'obligation-status': 'general/what-are-obligations',

  // Transactions
  'transaction-detail-type': 'general/what-are-transactions',
  'transaction-status': 'general/what-are-transactions',

  // Fulfillments
  'fulfillment-status': 'general/what-is-a-fulfillment',
}

/**
 * Pages that walk through the WordPress plugin, and what every other platform
 * shows instead. A slug swaps in a neutral page on the same subject. Null means
 * no neutral page exists, so the topic offers no documentation there.
 */
const NON_WORDPRESS_DOCS: Record<string, string | null> = {
  // Opens with "hover over Siren in the WordPress sidebar".
  'getting-started/create-a-program-in-siren': 'general/what-are-programs',
  // Walks through WordPress user registration settings.
  'getting-started/managing-collaborators-affiliates': 'general/what-is-a-collaborator',
  // Owners are set on the product edit screen of a commerce plugin.
  'general/collaborator-product-sold': 'general/what-is-an-engagement',
  // Attribution comes from the WordPress post author field.
  'general/blog-post-visited': null,
}

/**
 * The documentation slug for a help topic on the current platform, or null
 * when the platform has none.
 */
export function docsSlugFor(topic: string, isWordPress: boolean): string | null {
  const slug = docsSlugMap[topic]
  if (!slug) return null
  if (isWordPress || !(slug in NON_WORDPRESS_DOCS)) return slug
  return NON_WORDPRESS_DOCS[slug]
}

/**
 * True when a topic has documentation, but only for WordPress. Its "Learn more"
 * link is hidden elsewhere instead of opening plugin instructions.
 */
export function isDocsHiddenOnPlatform(topic: string, isWordPress: boolean): boolean {
  return Boolean(docsSlugMap[topic]) && docsSlugFor(topic, isWordPress) === null
}

/**
 * Hook to fetch documentation content.
 * Server-side caching handles performance - no client-side cache needed.
 *
 * @param topic - The help topic key
 * @param enabled - Whether to fetch (allows lazy loading)
 */
export function useDocsContent(topic: string | null, enabled = true): DocsContent {
  const { isWordPress } = usePlatform()
  const [state, setState] = useState<DocsContent>({
    slug: null,
    title: '',
    markdown: '',
    isLoading: false,
    error: null,
  })

  useEffect(() => {
    if (!topic || !enabled) {
      setState({ slug: null, title: '', markdown: '', isLoading: false, error: null })
      return
    }

    const slug = docsSlugFor(topic, isWordPress)
    if (!slug) {
      // No documentation mapping for this topic
      setState({ slug: null, title: '', markdown: '', isLoading: false, error: null })
      return
    }

    setState((prev) => ({ ...prev, isLoading: true, error: null }))

    docsApi
      .getBySlug(slug)
      .then((content: DocumentationContent) => {
        setState({
          ...content,
          isLoading: false,
          error: null,
        })
      })
      .catch((err: Error) => {
        setState({
          slug: null,
          title: '',
          markdown: '',
          isLoading: false,
          error: err.message,
        })
      })
  }, [topic, enabled, isWordPress])

  return state
}
