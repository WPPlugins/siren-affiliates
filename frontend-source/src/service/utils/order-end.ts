import type { RecordChainOrderEnd } from '@core/types/record-chain'

type Translate = (text: string) => string

/** How an order ended, as a word on the sale. With no kind, it only ended. */
export function orderEndStatus(orderEnd: RecordChainOrderEnd | null | undefined, translate: Translate): string {
  switch (orderEnd) {
    case 'refund':
      return translate('Refunded')
    case 'cancelled':
      return translate('Cancelled')
    case 'voided':
      return translate('Voided')
    default:
      return translate('Order ended')
  }
}

/**
 * What one refund line is called. Only a refund leaves part of an order
 * standing, so a line with no kind that left some of the order is one.
 */
export function refundWord(kind: RecordChainOrderEnd | null | undefined, orderLeft: boolean, translate: Translate): string {
  switch (kind ?? (orderLeft ? 'refund' : null)) {
    case 'refund':
      return translate('Refund')
    case 'cancelled':
      return translate('Cancelled')
    case 'voided':
      return translate('Voided')
    default:
      return translate('Order ended')
  }
}
