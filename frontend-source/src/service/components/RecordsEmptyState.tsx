import { Upload } from 'lucide-react'
import { Link } from '@service/components/Link'
import { Button } from '@service/components/ui'
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'
import { recordImportPath, type RecordListKind } from '@core/constants/recordImports'

/** Where a merchant connects a store in Siren Cloud. */
const INTEGRATIONS_PATH = '/settings/integrations'

/** Where a merchant makes an API key in Siren Cloud. */
const API_KEYS_PATH = '/settings/developer/api-keys'

interface SetupLink {
  to: string
  label: string
}

interface EmptyCopy {
  title: string
  body: string
  links: SetupLink[]
}

/**
 * What an empty Customers, Products or Coupon codes page says: how records of
 * the kind arrive, with links to set that up. Siren keeps one list of each
 * for the whole organization, linked across every store and integration, so
 * the page shows whichever integrations the org runs, and says this until
 * the first record arrives.
 *
 * It offers Import where the CSV importer takes the kind
 * ({@see recordImportPath}) and the platform runs imports. WordPress has no
 * Siren Cloud settings to link to, so there it only says where records come
 * from.
 */
export function RecordsEmptyState({ kind }: { kind: RecordListKind }) {
  const { translate } = useTranslation()
  const { isWordPress, capabilities } = usePlatform()
  const importPath = capabilities.recipeImport !== false ? recordImportPath(kind) : null
  const copy = emptyCopy(kind, isWordPress, translate)

  return (
    <div className="mx-auto max-w-xl space-y-3 text-left text-sm" data-testid={`${kind}-empty-state`}>
      <p className="font-medium text-foreground">{copy.title}</p>
      <p className="text-muted-foreground">{copy.body}</p>
      {importPath || copy.links.length > 0 ? (
        <div className="flex flex-wrap items-center gap-3">
          {importPath ? (
            <Button size="sm" asChild>
              <Link to={importPath}>
                <Upload className="h-4 w-4" aria-hidden="true" />
                {translate('Import')}
              </Link>
            </Button>
          ) : null}
          {copy.links.map((link) => (
            <Link key={link.to} to={link.to} className="text-primary hover:underline">
              {link.label}
            </Link>
          ))}
        </div>
      ) : null}
    </div>
  )
}

function emptyCopy(kind: RecordListKind, isWordPress: boolean, translate: (text: string) => string): EmptyCopy {
  const connect = { to: INTEGRATIONS_PATH, label: translate('Connect a store') }

  if (kind === 'customer') {
    return isWordPress
      ? {
          title: translate('No customers yet'),
          body: translate('Customers arrive from the store plugins on this site, such as WooCommerce, when a shopper buys or signs up.'),
          links: [],
        }
      : {
          title: translate('No customers yet'),
          body: translate(
            'Customers arrive from your connected stores when a shopper buys or signs up. Siren keeps one list for every store you connect. A sale your code sends through the API doesn’t add a customer.'
          ),
          links: [connect],
        }
  }

  if (kind === 'product') {
    return {
      title: translate('No products yet'),
      body: translate(
        'Products arrive from your connected stores, and from the items of each sale your code sends through the API. Siren keeps one list for every store, so a product sold in two places can be merged into one.'
      ),
      links: isWordPress ? [] : [connect, { to: API_KEYS_PATH, label: translate('Send sales through the API') }],
    }
  }

  return isWordPress
    ? {
        title: translate('No coupon codes yet'),
        body: translate('Coupon codes arrive from a store plugin on this site that has coupons, such as WooCommerce, when it saves a code or a shopper uses one.'),
        links: [],
      }
    : {
        title: translate('No coupon codes yet'),
        body: translate(
          'Coupon codes arrive from a connected store that has coupons, such as WooCommerce, Shopify or Stripe, when it saves a code or a shopper uses one. Once a store is connected, you can also add a code by hand.'
        ),
        links: [connect],
      }
}
