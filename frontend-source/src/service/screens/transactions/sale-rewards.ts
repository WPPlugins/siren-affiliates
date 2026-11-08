import type { RecordChainConversion, RecordChainObligation, RecordChainPayout, RecordChainResponse } from '@core/types/record-chain'

/** One reward a sale won, and the payout it went into when it has one. */
export interface SaleReward {
  collaborator: { id: number; name: string | null }
  conversion: RecordChainConversion
  obligation: RecordChainObligation
  payout: RecordChainPayout | null
}

/**
 * The rewards this sale won, from the chain already read for its chart. A
 * renewal's reward is its own sale's, so a family's other rewards are left out.
 * A caller who may not read rewards gets none.
 */
export function saleRewards(chain: RecordChainResponse | null): SaleReward[] {
  if (!chain) return []

  return (chain.chains ?? [])
    .filter((one) => one.rewardsShown)
    .flatMap((one) =>
      one.paths.flatMap((path) =>
        path.conversions.flatMap((conversion) => {
          const obligation = path.obligations.find((candidate) => candidate.id === conversion.obligationId)

          if (conversion.transactionId !== chain.record.id || !obligation) return []

          return [{
            collaborator: path.engagement.collaborator,
            conversion,
            obligation,
            payout: (one.payouts ?? []).find((payout) => payout.id === obligation.payoutId) ?? null,
          }]
        }),
      ),
    )
}

/** What the rewards that still stand come to, by currency. */
export function standingTotals(rewards: SaleReward[]): Array<[string, number]> {
  const totals = new Map<string, number>()

  rewards.forEach(({ conversion, obligation }) => {
    if (!conversion.won || obligation.value === undefined) return
    const currency = obligation.currency ?? ''
    totals.set(currency, (totals.get(currency) ?? 0) + obligation.value)
  })

  return [...totals.entries()]
}

/** The opportunity the sale was recorded on, as the chain read it. */
export function saleOpportunityId(chain: RecordChainResponse | null): number | null {
  if (!chain) return null

  const sale = [...(chain.chains ?? []).flatMap((one) => one.transactions), ...(chain.emptySale ? [chain.emptySale.transaction] : [])].find((transaction) => transaction.id === chain.record.id)

  return sale?.opportunityId ?? null
}

/**
 * The coupon codes the chart names for this sale. A sale recorded before Siren
 * linked coupon uses to sales has no use that names it, though its chart can
 * still name the code. A use that names another sale says nothing about this one.
 */
export function saleCouponCodes(chain: RecordChainResponse | null): string[] {
  if (!chain) return []

  return [...new Set((chain.chains ?? []).flatMap((one) =>
    one.paths.flatMap(({ engagement }) =>
      engagement.couponCode && (engagement.couponCodeSale == null || engagement.couponCodeSale === chain.record.id) ? [engagement.couponCode] : [],
    ),
  ))]
}
