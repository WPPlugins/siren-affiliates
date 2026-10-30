import { useRecordCapability } from '@service/hooks/useRecordCapability'
import { useTranslation } from '@service/i18n'

/**
 * Says so when no active integration provides customers any more, but
 * customers from before are kept. They stay, and their links still credit
 * collaborators.
 */
export function CustomersBanner() {
  const { translate } = useTranslation()
  const capability = useRecordCapability('customer')

  if (!capability || capability.available || !capability.hasRecords) {
    return null
  }

  return (
    <div role="status" className="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-100">
      {translate(
        'No active integration provides customers. These customers are kept from before, and their links still credit collaborators. Turn on a store integration that records customers to add new ones.'
      )}
    </div>
  )
}

/**
 * What the Customers screen says when no integration provides customers and
 * none are kept: it is never redirected.
 */
export function NoCustomersProvided() {
  const { translate } = useTranslation()

  return (
    <p className="py-8 text-center text-sm text-muted-foreground">
      {translate('No active integration provides customers. Turn on a store integration that records customers to manage them here.')}
    </p>
  )
}
