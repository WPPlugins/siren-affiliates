import { useEffect, useState } from 'react'
import type { SaleRuleOption } from '@core/types/sale-rule'
import { saleRulesApi } from '@service/api/sale-rules'

/**
 * The sale rules a builder offers, loaded once as it opens. When they cannot
 * be listed the builder shows the load error, and a save leaves the saved
 * ones alone.
 */
export function useSaleRules(): { rules: SaleRuleOption[]; loading: boolean; failed: boolean } {
  const [state, setState] = useState<{ rules: SaleRuleOption[]; loading: boolean; failed: boolean }>({ rules: [], loading: true, failed: false })

  useEffect(() => {
    let live = true
    saleRulesApi.list().then(
      (rules) => live && setState({ rules, loading: false, failed: false }),
      () => live && setState({ rules: [], loading: false, failed: true }),
    )
    return () => {
      live = false
    }
  }, [])

  return state
}
