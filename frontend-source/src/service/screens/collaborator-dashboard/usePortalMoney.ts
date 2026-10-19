import { useCallback, useMemo } from 'react'
import { formatMoney, formatCompactMoney } from '@core/utils/currency'
import type { CurrencyDefinition } from '@core/utils/currency'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'

export interface PortalMoney {
  /** Formats an amount from the API, held in the currency's smallest unit. */
  formatMoney: (amount: number | string | null | undefined, code?: string | null) => string
  /** A short amount for a chart axis. */
  formatCompactMoney: (amount: number | null | undefined, code?: string | null) => string
}

/**
 * Formats amounts on the collaborator portal.
 *
 * A collaborator may not read the org's currency list. Their own record
 * already names every credit currency they can hold, with its symbol, so the
 * portal draws custom currencies from that.
 */
export function usePortalMoney(): PortalMoney {
  const balances = useCollaboratorDashboardStore((state) => state.profile?.creditBalances)

  const definitions = useMemo<CurrencyDefinition[]>(
    () =>
      (balances ?? []).map((balance) => ({
        code: balance.currency,
        name: balance.name,
        symbol: balance.symbol,
        symbolPosition: balance.symbolPosition,
        type: 'internal',
      })),
    [balances]
  )

  const format = useCallback<PortalMoney['formatMoney']>(
    (amount, code) => formatMoney(amount, code, { definitions }),
    [definitions]
  )
  const compact = useCallback<PortalMoney['formatCompactMoney']>(
    (amount, code) => formatCompactMoney(amount, code, definitions),
    [definitions]
  )

  return { formatMoney: format, formatCompactMoney: compact }
}
