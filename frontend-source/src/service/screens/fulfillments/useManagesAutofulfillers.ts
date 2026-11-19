import { usePermits } from '@service/components/permissions'
import { usePlatform } from '@service/contexts/platform'

/**
 * Whether the session's role may change anything the Autofulfillers dialog
 * shows: a payout rule, or the payout provider keys. A role that may change
 * neither opens the dialog to read the rules, so its button and title say
 * View rather than Manage.
 */
export function useManagesAutofulfillers(): boolean {
  const permits = usePermits()
  const credentials = usePlatform().capabilities.payoutCredentials !== false && permits('update', 'payout_credentials')

  return credentials || permits('create', 'autofulfiller') || permits('update', 'autofulfiller') || permits('delete', 'autofulfiller')
}
