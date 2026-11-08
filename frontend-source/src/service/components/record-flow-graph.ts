import type { FlowEdge, FlowEdgeKind, FlowGraphModel, FlowLane, FlowNode } from '@service/components/flow-graph'
import type {
  RecordChain,
  RecordChainConversion,
  RecordChainEmptyReason,
  RecordChainEmptySale,
  RecordChainEngagement,
  RecordChainNotCredited,
  RecordChainObligation,
  RecordChainOpportunity,
  RecordChainPath,
  RecordChainPayout,
  RecordChainReason,
  RecordChainRefund,
  RecordChainTransaction,
  RecordChainType,
} from '@core/types/record-chain'

/** A chart's columns: engagement, sale, conversion, reward, payout. A sale with no engagement starts at its opportunity. */
const PHASE = { engagement: 0, sale: 1, conversion: 2, reward: 3, payout: 4 } as const

/** How many of a sale's newest renewals stay out of the fold. */
const RENEWALS_KEPT = 2

/** Why a branch stopped. Each stop's title is one of these, and its text is its note where one exists. */
export type RecordStopKind = 'no_sale' | 'no_sale_yet' | 'no_conversion' | 'no_reward' | 'nothing_owed' | 'not_paid' | RecordChainEmptyReason

/** What a stop with no note says about a sale no conversion came from. Beyond what the chain says, another path won it, or several engagements have ended. */
export type RecordStopNotCredited = RecordChainNotCredited | 'another_credited' | 'engagements_ended'

export type RecordNodeData =
  | { type: 'engagement'; path: RecordChainPath; engagement: RecordChainEngagement; opportunityId: number }
  | { type: 'opportunity'; opportunity: RecordChainOpportunity }
  | { type: 'transaction'; transaction: RecordChainTransaction }
  | { type: 'refund'; refund: RecordChainRefund; whole: boolean; orderLeft: boolean }
  | { type: 'conversion'; conversion: RecordChainConversion; name: string | null; renews: number | null }
  | { type: 'obligation'; obligation: RecordChainObligation; note: RecordChainReason | null; replaces: number | null; paid: boolean }
  | { type: 'payout'; payout: RecordChainPayout; collaborator: string | null; holdsMore: boolean }
  | { type: 'stop'; stop: RecordStopKind; path: RecordChainPath | null; reason: RecordChainReason | null; conversion: RecordChainConversion | null; opportunityId?: number | null; notCredited?: RecordStopNotCredited | null }

export type RecordFlowModel = FlowGraphModel<RecordNodeData>
export type RecordFlowNode = FlowNode<RecordNodeData>

export interface RecordGraph {
  model: RecordFlowModel
  /** The node of the record on the screen. */
  current: string | null
  /** Notes on an opportunity that no card can hold. */
  looseReasons: RecordChainReason[]
}

/** The record's id in the graph. A chart shows one card per record, whichever chain it came from. */
export function recordNodeId(type: RecordChainType | 'payout' | 'opportunity', id: number): string {
  return `${type}:${id}`
}

class Builder {
  nodes = new Map<string, RecordFlowNode>()
  edges = new Map<string, FlowEdge>()
  lanes = new Map<string, FlowLane>()

  lane(id: string, foldable = false): string {
    if (!this.lanes.has(id)) this.lanes.set(id, foldable ? { id, foldable } : { id })
    return id
  }

  node(id: string, phase: number, lane: string | null, data: RecordNodeData, options: { countsWhenLast?: boolean; dashed?: boolean } = {}): RecordFlowNode {
    let node = this.nodes.get(id)
    if (!node) {
      node = { id, phase, lanes: [], data, countsWhenLast: options.countsWhenLast ?? false, dashed: options.dashed }
      this.nodes.set(id, node)
    }
    if (lane !== null && !node.lanes.includes(lane)) node.lanes.push(lane)
    return node
  }

  edge(from: string, to: string, kind: FlowEdgeKind = '', ref = false, carries?: [string, string]) {
    const key = `${from}>${to}`
    const edge = this.edges.get(key)

    if (edge) {
      if (carries) edge.carries = [...(edge.carries ?? []), carries]
      return
    }

    this.edges.set(key, { from, to, kind, ...(ref ? { ref } : {}), ...(carries ? { carries: [carries] } : {}) })
  }
}

/** The stop that says why a conversion earned nothing, when it did. */
function stopAfterConversion(conversion: RecordChainConversion): RecordStopKind {
  if (conversion.reversed) return 'not_paid'
  return conversion.wonNothing ? 'nothing_owed' : 'no_reward'
}

/**
 * Turns the chains behind a record into one graph. A record on several chains
 * or paths is one card, and the paths merge into it. A lane is one sale on one
 * engagement, or one renewal, refund or stopped branch.
 */
export function buildRecordGraph(
  chains: RecordChain[],
  record: { type: RecordChainType; id: number },
  options: { scopeTransactionId?: number | null; replaced?: { id: number; replacedBy: number } | null; emptySale?: RecordChainEmptySale | null } = {},
): RecordGraph {
  const graph = new Builder()
  const { scopeTransactionId = null, replaced = null, emptySale = null } = options
  const looseReasons: RecordChainReason[] = []

  chains.forEach((chain) => {
    const sales = new Map(chain.transactions.map((transaction) => [transaction.id, transaction]))
    const payouts = new Map((chain.payouts ?? []).map((payout) => [payout.id, payout]))

    chain.paths.forEach((path) => buildPath(graph, chain, path, sales, payouts, scopeTransactionId, replaced))

    const usedSales = new Set(chain.paths.flatMap((path) => path.conversions.map((conversion) => conversion.transactionId)))
    if (scopeTransactionId !== null) usedSales.add(scopeTransactionId)
    if (chain.transactions.length === 1 && chain.paths.some((path) => path.state === 'lost' && path.conversions.length === 0)) usedSales.add(chain.transactions[0].id)
    const lastPath = chain.paths[chain.paths.length - 1]
    const reasons = [...chain.otherReasons]

    // A sale that no conversion came from stops at a card of its own, with the note about it.
    chain.transactions
      .filter((transaction) => !usedSales.has(transaction.id))
      .forEach((transaction) => {
        const reasonAt = reasons.findIndex((reason) => reason.records?.some((linked) => linked.type === 'transaction' && linked.id === transaction.id))
        const reason = reasonAt >= 0 ? reasons.splice(reasonAt, 1)[0] : null
        const lane = graph.lane(`sale-${transaction.id}`)
        const notCredited = reason ? null : transaction.notCredited
        const named = notCredited ? notCredited.engagementIds : (reason?.records?.filter((linked) => linked.type === 'engagement').map((linked) => linked.id) ?? [])
        // A note, or what the engagements say now, tells which of them a sale with no conversion reached. Without either the card stands alone.
        const from = chain.paths.filter((path) => named.includes(path.engagement.id))
        const saleId = recordNodeId('transaction', transaction.id)

        graph.node(saleId, PHASE.sale, lane, { type: 'transaction', transaction })
        from.forEach((path) => {
          const engagementId = engagementNode(graph, chain, path, lane)
          graph.edge(engagementId, saleId, 'end')
        })
        addRefunds(graph, transaction, null)

        const stopId = `stop:sale:${transaction.id}`
        graph.node(stopId, PHASE.conversion, lane, {
          type: 'stop',
          stop: 'no_conversion',
          path: from[0] ?? lastPath,
          reason,
          conversion: null,
          notCredited: notCredited?.reason === 'engagement_ended' && from.length > 1 ? 'engagements_ended' : notCredited?.reason,
        }, { dashed: true })
        graph.edge(saleId, stopId, 'end')
      })

    looseReasons.push(...reasons)
  })

  if (emptySale) addEmptySale(graph, emptySale)

  // A payout's total can hold rewards the chart doesn't draw, such as those of other sales.
  graph.nodes.forEach((node) => {
    if (node.data.type !== 'payout') return

    const { payout } = node.data
    const drawn = new Map<number, number>()

    chains.forEach((chain) => chain.paths.forEach((path) => path.obligations.forEach((obligation) => {
      if (obligation.payoutId === payout.id) drawn.set(obligation.id, obligation.value ?? 0)
    })))

    node.data.holdsMore = [...drawn.values()].reduce((sum, value) => sum + value, 0) < payout.value
  })

  // The record the screen is about is the one that took its place, once a refund replaced it.
  const currentId = replaced ? recordNodeId('obligation', replaced.replacedBy) : recordNodeId(record.type, record.id)

  return {
    model: { lanes: [...graph.lanes.values()], nodes: [...graph.nodes.values()], edges: [...graph.edges.values()] },
    current: graph.nodes.has(currentId) ? currentId : null,
    looseReasons,
  }
}

/** A sale nothing came of: its opportunity when it has one, the sale, and a stop that says why, all on one line. */
function addEmptySale(graph: Builder, { reason, transaction, opportunity }: RecordChainEmptySale) {
  const lane = graph.lane(`sale-${transaction.id}`)
  const saleId = recordNodeId('transaction', transaction.id)

  graph.node(saleId, PHASE.sale, lane, { type: 'transaction', transaction })

  if (opportunity) {
    const opportunityId = recordNodeId('opportunity', opportunity.id)
    graph.node(opportunityId, PHASE.engagement, lane, { type: 'opportunity', opportunity })
    graph.edge(opportunityId, saleId)
  }

  addRefunds(graph, transaction, null)

  const stopId = `stop:sale:${transaction.id}`
  graph.node(stopId, PHASE.conversion, lane, { type: 'stop', stop: reason, path: null, reason: null, conversion: null, opportunityId: transaction.opportunityId }, { dashed: true })
  graph.edge(saleId, stopId, 'end')
}

function engagementNode(graph: Builder, chain: RecordChain, path: RecordChainPath, lane: string | null): string {
  const id = recordNodeId('engagement', path.engagement.id)
  graph.node(id, PHASE.engagement, lane, { type: 'engagement', path, engagement: path.engagement, opportunityId: chain.opportunity.id })
  return id
}

function addRefunds(graph: Builder, sale: RecordChainTransaction, firstConversion: string | null) {
  const refunds = sale.refunds ?? []

  refunds.forEach((refund, index) => {
    const lane = graph.lane(`refund-${refund.id}`)
    const id = `refund:${refund.id}`

    // A refund is of the whole order only when it alone gave back all of it, not when an earlier refund had given back the rest.
    // Anything but the newest left part of the order standing, even when the order later ended.
    const orderLeft = sale.refunded === 'part' || index < refunds.length - 1
    graph.node(id, PHASE.sale, lane, { type: 'refund', refund, whole: sale.amount != null && refund.value >= sale.amount, orderLeft })
    graph.edge(recordNodeId('transaction', sale.id), id, 'refund')
    if (firstConversion) graph.edge(id, firstConversion, 'refund', true)
  })
}

function buildPath(
  graph: Builder,
  chain: RecordChain,
  path: RecordChainPath,
  sales: Map<number, RecordChainTransaction>,
  payouts: Map<number, RecordChainPayout>,
  scope: number | null,
  replaced: { id: number; replacedBy: number } | null,
) {
  const { engagement } = path
  const engagementId = recordNodeId('engagement', engagement.id)

  if (path.conversions.length === 0) {
    const lane = graph.lane(`path-${engagement.id}`)
    engagementNode(graph, chain, path, lane)
    // An engagement that lost lost to a sale, even on a screen about the engagement.
    const only = path.state === 'lost' && chain.transactions.length === 1 ? chain.transactions[0] : undefined
    const madeAfter = only?.dateCreated && engagement.dateCreated && new Date(engagement.dateCreated) > new Date(only.dateCreated)
    const lostTo = madeAfter ? undefined : only
    const sale = scope === null ? lostTo : sales.get(scope)

    if (sale) {
      const saleId = recordNodeId('transaction', sale.id)
      graph.node(saleId, PHASE.sale, lane, { type: 'transaction', transaction: sale })
      graph.edge(engagementId, saleId, 'end')
      addRefunds(graph, sale, null)

      const stopId = `stop:engagement:${engagement.id}`
      // Saying no engagement was credited would be false of a sale another path won.
      const anotherWon = chain.paths.some((other) => other !== path && other.conversions.some((conversion) => conversion.transactionId === sale.id))
      graph.node(stopId, PHASE.conversion, lane, {
        type: 'stop',
        stop: 'no_conversion',
        path,
        reason: path.reason,
        conversion: null,
        notCredited: path.notCredited ?? (anotherWon ? 'another_credited' : null),
      }, { dashed: true })
      graph.edge(saleId, stopId, 'end')
      return
    }

    const stopId = `stop:engagement:${engagement.id}`
    graph.node(stopId, PHASE.sale, lane, { type: 'stop', stop: path.state === 'open' ? 'no_sale_yet' : 'no_sale', path, reason: path.reason, conversion: null }, { dashed: true })
    graph.edge(engagementId, stopId, 'end')
    return
  }

  const ordered = [...path.conversions].sort((a, b) => a.id - b.id)
  const renewals = ordered.filter((conversion) => conversion.type === 'renewal')
  const olderRenewals = new Set(renewals.slice(0, Math.max(0, renewals.length - RENEWALS_KEPT)).map((conversion) => conversion.id))
  const firstConversionOfSale = new Map<number, RecordChainConversion>()

  ordered.forEach((conversion) => {
    const lane = graph.lane(`conversion-${conversion.id}`, olderRenewals.has(conversion.id))
    const sale = conversion.transactionId === null ? undefined : sales.get(conversion.transactionId)
    const conversionId = recordNodeId('conversion', conversion.id)
    const original = sale?.renewalOf != null ? firstConversionOfSale.get(sale.renewalOf) : undefined

    if (sale && !firstConversionOfSale.has(sale.id)) firstConversionOfSale.set(sale.id, conversion)

    let before: string

    if (sale) {
      before = recordNodeId('transaction', sale.id)
      graph.node(before, PHASE.sale, lane, { type: 'transaction', transaction: sale })

      if (original && sale.renewalOf != null) {
        // A renewal hangs under the sale it renews, and starts its own lane there.
        graph.edge(recordNodeId('transaction', sale.renewalOf), before, 'renew', false, [`conversion-${original.id}`, lane])
        graph.edge(before, recordNodeId('conversion', original.id), 'renew', true)
      } else {
        engagementNode(graph, chain, path, lane)
        graph.edge(engagementId, before)
      }
    } else {
      engagementNode(graph, chain, path, lane)
      before = engagementId
    }

    const stands = conversion.won
    graph.node(conversionId, PHASE.conversion, lane, {
      type: 'conversion',
      conversion,
      name: engagement.collaborator.name,
      renews: original?.id ?? null,
    }, { countsWhenLast: stands && !chain.rewardsShown })
    graph.edge(before, conversionId, !stands && conversion.status === 'rejected' ? 'end' : '')

    if (sale) addRefunds(graph, sale, conversionId)

    const obligation = path.obligations.find((candidate) => candidate.id === conversion.obligationId)
    const reason = conversion.reason ?? (conversion.reversed || !conversion.won ? path.reason : null)

    if (!obligation) {
      if (chain.rewardsShown && !stands) {
        const stopId = `stop:conversion:${conversion.id}`
        graph.node(stopId, PHASE.reward, lane, { type: 'stop', stop: stopAfterConversion(conversion), path, reason, conversion }, { dashed: true })
        graph.edge(conversionId, stopId, 'end')
      } else if (chain.rewardsShown && conversion.wonNothing) {
        const stopId = `stop:conversion:${conversion.id}`
        graph.node(stopId, PHASE.reward, lane, { type: 'stop', stop: 'nothing_owed', path, reason, conversion }, { dashed: true })
        graph.edge(conversionId, stopId, 'end')
      }
      return
    }

    const payout = obligation.payoutId == null ? undefined : payouts.get(obligation.payoutId)
    const obligationId = recordNodeId('obligation', obligation.id)
    graph.node(obligationId, PHASE.reward, lane, {
      type: 'obligation',
      obligation,
      note: stands ? (conversion.reason ?? null) : null,
      replaces: replaced?.replacedBy === obligation.id ? replaced.id : null,
      paid: payout?.status === 'paid',
    }, { countsWhenLast: stands })
    graph.edge(conversionId, obligationId)

    if (conversion.reversed) {
      const stopId = `stop:conversion:${conversion.id}`
      graph.node(stopId, PHASE.payout, lane, { type: 'stop', stop: 'not_paid', path, reason, conversion }, { dashed: true })
      graph.edge(obligationId, stopId, 'end')
      return
    }

    if (payout) {
      const payoutId = recordNodeId('payout', payout.id)
      graph.node(payoutId, PHASE.payout, lane, { type: 'payout', payout, collaborator: engagement.collaborator.name, holdsMore: false }, { countsWhenLast: true })
      graph.edge(obligationId, payoutId)
    }
  })
}

/**
 * Where a stop's note link goes. A note only shows in the timelines of the
 * records it's linked to, so a note on the screen's record opens right here,
 * and any other opens on its own record's screen.
 */
export function noteLinkTarget(
  reason: RecordChainReason,
  record: { type: RecordChainType; id: number },
): { samePage: boolean; to: string } {
  const hash = `#note-${reason.noteId}`
  const records = reason.records ?? []

  if (records.length === 0 || records.some((linked) => linked.type === record.type && linked.id === record.id)) {
    return { samePage: true, to: hash }
  }

  // A payout has no screen of its own to open a note on.
  const elsewhere = records.find((linked) => linked.type !== 'payout')

  if (!elsewhere) return { samePage: true, to: hash }

  return { samePage: false, to: `/${elsewhere.type}s/${elsewhere.id}${hash}` }
}
