import { useEffect } from 'react'
import { useFulfillmentsStore } from '@service/stores/fulfillments'
import { useAutofulfillersStore } from '@service/stores/autofulfillers'
import { useBoundedRefresh } from '@service/hooks/useBoundedRefresh'
import { fulfillmentMaySendSoon, unsentPayoutCount } from '@service/utils/payout-refresh'

/**
 * Keeps the list's counts current while the background worker sends automatic
 * payouts, which it does seconds after they appear. Renders nothing. It is its
 * own component because editions without automatic payouts have no
 * autofulfillers store to call, and the list renders this only where they ship.
 */
export function FulfillmentsAutoRefresh() {
  const { items, isLoading, refreshList } = useFulfillmentsStore()
  const {
    items: autofulfillers,
    methods: fulfillmentMethods,
    fetchAll: fetchAutofulfillers,
    fetchMethods: fetchFulfillmentMethods,
  } = useAutofulfillersStore()

  // Only a row with payouts still to send needs to know which currencies pay
  // automatically, so a list of settled fulfillments asks for nothing more.
  const hasUnsentPayouts = items.some((row) => unsentPayoutCount(row) > 0)
  useEffect(() => {
    if (!hasUnsentPayouts) return
    fetchAutofulfillers()
    fetchFulfillmentMethods()
  }, [hasUnsentPayouts, fetchAutofulfillers, fetchFulfillmentMethods])

  // A load clears this for a moment, so sending payouts from the list starts a
  // new period.
  const rowsMaySendSoon =
    !isLoading && items.some((row) => fulfillmentMaySendSoon(row, autofulfillers, fulfillmentMethods))

  useBoundedRefresh(rowsMaySendSoon, refreshList)

  return null
}
