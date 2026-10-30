import { ShoppingCart } from 'lucide-react'
import type { CreditBalance } from '@core/types/collaborator'
import { useTranslation } from '@service/i18n'

interface CreditRedeemHintProps {
  balances: CreditBalance[]
}

/**
 * Tells a collaborator how to spend their store credit.
 *
 * Credit comes off an order at a store's checkout, applied for the
 * collaborator when they sign in there. On WordPress the site is the store,
 * so one line says so. On Siren Cloud each balance names the stores whose
 * checkout takes it (`redeemAt`), and a balance no store can take yet says
 * that instead, so nobody goes looking for a checkout that won't take it.
 */
export function CreditRedeemHint({ balances }: CreditRedeemHintProps) {
  const { translate } = useTranslation()

  if (balances.length === 0) {
    return null
  }

  const listed = balances.filter((balance) => balance.redeemAt !== undefined)

  if (listed.length === 0) {
    return (
      <p className="flex items-start gap-2 mt-3 text-sm text-muted-foreground" data-testid="credit-redeem-hint">
        <ShoppingCart className="h-4 w-4 mt-0.5 flex-shrink-0" />
        <span>
          {translate('Sign in on this site when you shop, and your credit comes off your order at checkout.')}
        </span>
      </p>
    )
  }

  return (
    <ul className="mt-3 space-y-1 text-sm text-muted-foreground" data-testid="credit-redeem-hint">
      {listed.map((balance) => {
        const redeemAt = balance.redeemAt ?? []
        const names = redeemAt.map((store) => store.name).filter((name) => name !== '')
        const where = names.length > 0 ? joinNames(names, translate('and')) : translate('your store')

        return (
          <li key={balance.currency} className="flex items-start gap-2" data-testid={`credit-redeem-hint-${balance.currency}`}>
            <ShoppingCart className="h-4 w-4 mt-0.5 flex-shrink-0" />
            <span>
              {redeemAt.length > 0
                ? `${balance.name}: ${translate('spend it at checkout on')} ${where}. ${translate('Sign in there with your account, and it comes off your order.')}`
                : `${balance.name}: ${translate('no store takes this credit at checkout yet.')}`}
            </span>
          </li>
        )
      })}
    </ul>
  )
}

function joinNames(names: string[], and: string): string {
  if (names.length <= 1) {
    return names[0] ?? ''
  }

  return `${names.slice(0, -1).join(', ')} ${and} ${names[names.length - 1]}`
}
