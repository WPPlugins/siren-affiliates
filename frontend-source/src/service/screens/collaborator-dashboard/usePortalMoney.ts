import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'

export interface PortalMoney {
  /** Formats a stored amount from the API through its currency's definition. */
  formatMoney: (amount: number | string | null | undefined, code?: string | null) => string
  /** A short amount for a chart axis. */
  formatCompactMoney: (amount: number | null | undefined, code?: string | null) => string
  /** The name to show for a currency, such as "US Dollar" or an org's "Fizz Points". */
  currencyName: (code?: string | null) => string
}

/**
 * Formats amounts on the collaborator portal.
 *
 * A collaborator may read the currency registry, so the portal formats
 * through the same definitions as the admin. An amount cannot read one way
 * to the collaborator and another way to the staff who pay it.
 */
export function usePortalMoney(): PortalMoney {
  const { formatMoney, formatCompactMoney, currencyName } = useMoneyFormatter()

  return { formatMoney, formatCompactMoney, currencyName }
}
