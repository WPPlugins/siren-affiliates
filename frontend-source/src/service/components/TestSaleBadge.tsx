import { FlaskConical } from 'lucide-react'
import { useTranslation } from '@service/i18n'

/**
 * The marker on every record a test sale made: its transaction, its
 * conversions and its rewards, and on a product a store's test mode sent. A
 * test sale is never paid and counts toward no usage or report, so nobody
 * should mistake it for a real referral.
 */
export function TestSaleBadge({ className, title }: { className?: string; title?: string }) {
  const { translate } = useTranslation()

  return (
    <span
      className={`status-badge status-yellow inline-flex items-center gap-1${className ? ` ${className}` : ''}`}
      title={title ?? translate('From a test sale. It is never paid.')}
      data-testid="test-sale-badge"
    >
      <FlaskConical className="h-3.5 w-3.5" aria-hidden="true" />
      {translate('Test')}
    </span>
  )
}
