import type { ProductListing } from '@service/api/products'
import { TestSaleBadge } from '@service/components/TestSaleBadge'
import { useTranslation } from '@service/i18n'
import { integrationName, isTestIntegration } from './integrationLabels'

/**
 * One store a product sells on: "WooCommerce · Main store", or just the
 * integration on a WordPress install, which is one store. A listing from a
 * store's test mode carries the Test badge.
 */
export function ListingBadge({ listing, propertyName }: { listing: ProductListing; propertyName?: string | null }) {
  const { translate } = useTranslation()
  const label = listing.propertyId > 0 && propertyName ? `${integrationName(listing.integration)} · ${propertyName}` : integrationName(listing.integration)

  return (
    <span className="inline-flex max-w-full items-center gap-1">
      <span
        className={`inline-flex max-w-full items-center rounded-md px-2 py-0.5 text-xs font-medium ${
          listing.removed ? 'bg-muted text-muted-foreground line-through' : 'bg-primary/10 text-foreground'
        }`}
      >
        <span className="truncate">{label}</span>
      </span>
      {isTestIntegration(listing.integration) && (
        <TestSaleBadge title={translate("From your store's test mode. It is kept apart from your live products.")} />
      )}
    </span>
  )
}
