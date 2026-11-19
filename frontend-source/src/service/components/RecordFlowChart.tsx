import { createContext, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { AlertTriangle, Ban, Check, CirclePause, Clock, Repeat, Undo2, X, type LucideIcon } from 'lucide-react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@service/components/ui/card'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { Link } from '@service/components/Link'
import { HelpTooltip } from '@service/components/help'
import { FlowGraph, type FlowFoldNode, type FlowGraphCaption, type FlowViewEntry, type FlowViewNode } from '@service/components/flow-graph'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { ApiRequestError } from '@service/api/client'
import { recordChainApi } from '@service/api/record-chain'
import { useTranslation } from '@service/i18n'
import { formatDate } from '@service/utils/format-date'
import { linkedRecordName } from '@service/utils/linked-record'
import { orderEndStatus, refundWord } from '@service/utils/order-end'
import { waitingMethodName } from '@service/utils/payout-waiting'
import { buildRecordGraph, noteLinkTarget, type RecordNodeData, type RecordStopKind } from './record-flow-graph'
import type { RecordChain, RecordChainConversion, RecordChainEmptySale, RecordChainEnding, RecordChainOrderEnd, RecordChainReason, RecordChainResponse, RecordChainType } from '@core/types/record-chain'

type Translate = (text: string) => string
type FormatMoney = (amount: number | string | null | undefined, code?: string | null, fallback?: string) => string

/** Fills `{name}` placeholders, so a sentence is translated whole and not built from pieces. */
function fill(template: string, values: Record<string, string | number>): string {
  return template.replace(/\{(\w+)\}/g, (match, name: string) => (name in values ? String(values[name]) : match))
}

/** A status as a word, such as "approved" read as "Approved". */
function statusWord(status: string): string {
  return status === '' ? status : status.charAt(0).toUpperCase() + status.slice(1)
}

const ROUTES: Record<RecordChainType, (id: number) => string> = {
  engagement: (id) => `/engagements/${id}`,
  conversion: (id) => `/conversions/${id}`,
  obligation: (id) => `/obligations/${id}`,
  transaction: (id) => `/transactions/${id}`,
}

/*
 * The words for a win that no longer stands. Each one says what happened and
 * nothing more. Rejected means it was turned down with no approval on record.
 * Reversed is said only when the win was approved first. The words for how an
 * order ended come from the kind on its refund lines. An order with no kind
 * says only that it ended.
 */

/** The status on a conversion whose win ended, by how it ended. */
export function endingStatus(ending: RecordChainEnding | null, orderEnd: RecordChainOrderEnd | null | undefined, translate: Translate): string {
  switch (ending) {
    case 'rejected':
      return translate('Rejected')
    case 'reversed':
    case 'reversed_by_order':
      return translate('Reversed after approval')
    case 'order_ended':
      switch (orderEnd) {
        case 'refund':
          return translate('Cancelled by the refund')
        case 'cancelled':
          return translate('Cancelled with the order')
        case 'voided':
          return translate('Cancelled when the order was voided')
        default:
          return translate('Cancelled when the order ended')
      }
    case 'partly_refunded':
      return translate('Cancelled by a partial refund')
    case 'deleted':
      return translate('Reward deleted')
    default:
      return translate('No longer credited')
  }
}

/** The line under the title when every win on the sale ended. */
function endingSummary(ending: RecordChain['ending'], orderEnd: RecordChainOrderEnd | null, translate: Translate): string {
  switch (ending) {
    case 'rejected':
      return translate('The credit for this sale was rejected.')
    case 'reversed':
      return translate('The credit for this sale was approved, then reversed.')
    case 'order_ended':
      switch (orderEnd) {
        case 'refund':
          return translate('The credit for this sale was cancelled because the order was refunded.')
        case 'cancelled':
          return translate('The credit for this sale was cancelled because the order was cancelled.')
        case 'voided':
          return translate('The credit for this sale was cancelled because the order was voided.')
        default:
          return translate('The credit for this sale was cancelled because the order ended.')
      }
    case 'reversed_by_order':
      switch (orderEnd) {
        case 'refund':
          return translate('The credit for this sale was approved, then reversed because the order was refunded.')
        case 'cancelled':
          return translate('The credit for this sale was approved, then reversed because the order was cancelled.')
        case 'voided':
          return translate('The credit for this sale was approved, then reversed because the order was voided.')
        default:
          return translate('The credit for this sale was approved, then reversed because the order ended.')
      }
    case 'partly_refunded':
      return translate('The reward for this sale was cancelled, because part of the order was refunded and the reward came to nothing.')
    case 'deleted':
      return translate('The reward for this sale was deleted.')
    default:
      return translate('The credit for this sale no longer stands.')
  }
}

/** The one way the chain's whole-order sales ended, or null when they differ or did not say. */
function chainOrderEnd(chain: RecordChain): RecordChainOrderEnd | null {
  const ends = new Set(chain.transactions.filter((sale) => sale.refunded === 'whole').map((sale) => sale.orderEnd ?? null))

  return ends.size === 1 ? [...ends][0] : null
}

function stopTitle(stop: RecordStopKind, translate: Translate): string {
  switch (stop) {
    case 'no_sale':
      return translate('No sale')
    case 'no_sale_yet':
      return translate('No sale yet')
    case 'no_conversion':
      return translate('No conversion')
    case 'no_reward':
    case 'nothing_owed':
      return translate('No reward')
    case 'not_paid':
      return translate('Not paid')
    case 'no_engagement':
    case 'no_engagement_before_sale':
    case 'unknown':
      return translate('No engagements')
    case 'no_opportunity':
      return translate('No opportunity')
    case 'unknown_tracking_id':
      return translate('Unknown tracking ID')
    case 'engagements_unreadable':
      return translate('No engagements to show')
  }
}

/** The way back to earning, after a referral already counted on a sale. */
const REPEAT_HINT = 'A repeat purchase earns again after a new referral visit or coupon, or under a program that pays on repeat sales.'

/** What a sale's stop says when it has no note. These are worked out from what the records say now, so each says only that. */
function notCreditedWords(data: Extract<RecordNodeData, { type: 'stop' }>, translate: Translate): string {
  switch (data.notCredited) {
    case 'engagement_used':
      return `${translate('The referral behind it already earned its reward on an earlier sale.')} ${translate(REPEAT_HINT)}`
    case 'engagement_used_reward_ended':
      return `${translate('The referral behind it already counted on an earlier sale, and that reward no longer stands.')} ${translate(REPEAT_HINT)}`
    case 'engagement_used_no_reward':
      return `${translate('The referral behind it already counted on an earlier sale, which paid no reward.')} ${translate(REPEAT_HINT)}`
    case 'engagement_used_later':
      return translate('The referral behind it counted on a later sale, not this one.')
    case 'engagement_ended':
      switch (data.path?.engagement.status) {
        case 'expired':
          return translate('This engagement has expired.')
        case 'cancelled':
          return translate('This engagement has been cancelled.')
        default:
          return translate('This engagement is no longer active.')
      }
    case 'engagements_ended':
      return translate('The engagements with this visitor are no longer active.')
    case 'not_awarded':
      return translate('This engagement is active, and earned no conversion on this sale. Check that its program is active and accepts sales.')
    case 'another_credited':
      return translate('Another engagement was credited for this sale, and this one was not.')
    default:
      return translate('No engagement was credited for this sale.')
  }
}

/** What a stop says when it has no note. */
function stopFallback(data: Extract<RecordNodeData, { type: 'stop' }>, translate: Translate): string {
  switch (data.stop) {
    case 'no_sale_yet':
      return translate('No sale yet.')
    case 'no_sale':
      return translate('No sale was credited to it.')
    case 'no_conversion':
      return notCreditedWords(data, translate)
    case 'nothing_owed':
      return translate('The reward came to nothing.')
    case 'no_reward':
      return translate('No reward was created.')
    case 'not_paid':
      return data.conversion?.ending ? endingStatus(data.conversion.ending, data.conversion.orderEnd, translate) : translate('No reason was recorded.')
    case 'no_engagement':
      return translate('No engagements were triggered on this sale, so no program applied.')
    case 'no_engagement_before_sale':
      return translate('No engagements were triggered before this sale, so no program applied.')
    case 'no_opportunity':
      return translate('No opportunity is on record for this sale, so no engagement was credited.')
    case 'unknown_tracking_id':
      return fill(translate("This sale names opportunity #{id}, which Siren doesn't have, so no engagement was credited."), { id: data.opportunityId ?? '' })
    case 'engagements_unreadable':
      return translate("This sale has conversions, but the engagements behind them can't be read.")
    case 'unknown':
      return translate('No engagements on this transaction.')
  }
}

interface StatusLine {
  icon: LucideIcon
  text: string
  /** The words in full, when `text` shortens them. */
  title?: string
}

/** The name in an email address. The whole address stays in the line's `title`. */
function shortName(email: string): string {
  return email.split('@')[0] || email
}

function conversionStatus(conversion: RecordChainConversion, translate: Translate): StatusLine {
  const by = conversion.decidedBy
  const who = by?.kind === 'member' ? by.name : by?.kind === 'organization' ? translate('the organization') : null

  if (conversion.ending && conversion.ending !== 'rejected') {
    return { icon: X, text: endingStatus(conversion.ending, conversion.orderEnd, translate) }
  }

  if (conversion.status === 'rejected') {
    if (by?.kind === 'system') return { icon: X, text: translate('Rejected automatically') }
    return who ? { icon: X, text: fill(translate('Rejected by {who}'), { who: (by?.kind === 'member' ? shortName(who) : who) }), title: who } : { icon: X, text: translate('Rejected') }
  }

  if (conversion.status === 'approved' || conversion.status === 'complete') {
    if (by?.kind === 'system') return { icon: Check, text: translate('Approved automatically') }
    return who ? { icon: Check, text: fill(translate('Approved by {who}'), { who: (by?.kind === 'member' ? shortName(who) : who) }), title: who } : { icon: Check, text: statusWord(conversion.status) }
  }

  return { icon: conversion.status === 'pending' ? Clock : Check, text: translate(statusWord(conversion.status)) }
}

/** A settled reward is only paid once its payout is, so a payout that failed or waits leaves it approved. */
export function obligationStatus(status: string, paid: boolean, translate: Translate): StatusLine {
  switch (status) {
    case 'draft':
    case 'pending':
      return { icon: Clock, text: translate('Waits for approval') }
    case 'approved':
      return { icon: Check, text: translate('Approved') }
    case 'complete':
      return { icon: Check, text: paid ? translate('Paid') : translate('Approved') }
    case 'rejected':
    case 'cancelled':
    case 'deleted':
      return { icon: X, text: translate(statusWord(status)) }
    default:
      return { icon: Check, text: translate(statusWord(status)) }
  }
}

export function payoutStatus(status: string, waiting: boolean, translate: Translate): StatusLine {
  if (waiting) return { icon: Clock, text: translate('Waiting') }

  switch (status) {
    case 'paid':
      return { icon: Check, text: translate('Paid') }
    case 'processing':
      return { icon: Clock, text: translate('Processing') }
    case 'failed':
      return { icon: AlertTriangle, text: translate('Failed') }
    default:
      return { icon: CirclePause, text: translate('Not sent') }
  }
}

const TWO_LINES = '[display:-webkit-box] overflow-hidden [-webkit-box-orient:vertical] [-webkit-line-clamp:2]'
const FOUR_LINES = '[display:-webkit-box] overflow-hidden [-webkit-box-orient:vertical] [-webkit-line-clamp:4]'

/** A payout's failure without the words each payout method wraps round it. The payout's status already says it failed. */
function failureWords(reason: string | null): string {
  return (reason ?? '').replace(/^(?:Stripe transfer|PayPal payout) failed for payout \d+:\s*/i, '').trim()
}

/**
 * Lets an email address wrap after its dots and its at sign, not at any letter.
 * An amount stays whole: no break at the point inside it, or before its currency code.
 */
function Breakable({ text }: { text: string }) {
  return (
    <>
      {text.replace(/(\d) ([A-Z]{3})\b/g, '$1\u00a0$2').split(/(?<=@|(?<![0-9])\.|\.(?![0-9]))(?=\S)/).map((part, index) => (
        <span key={index}>
          {index > 0 && <wbr />}
          {part}
        </span>
      ))}
    </>
  )
}

function Status({ line }: { line: StatusLine }) {
  const Icon = line.icon
  // A name moves to the next line whole, and a name too long for the card ends in dots. The title holds all of it.
  const name = line.title ? shortName(line.title) : null
  const at = name ? line.text.indexOf(name) : -1

  return (
    <span className="flex items-start gap-1 text-muted-foreground">
      <Icon className="mt-0.5 h-3 w-3 flex-none" aria-hidden="true" />
      <span className="min-w-0" title={line.title}>
        {at < 0 || !name ? (
          line.text
        ) : (
          <>
            {line.text.slice(0, at)}
            <span className="inline-block max-w-full truncate align-bottom">{name}</span>
            {line.text.slice(at + name.length)}
          </>
        )}
      </span>
    </span>
  )
}

/** A record the portal page can open: the chart's own records, by type. */
type PortalTarget = { type: 'engagement' | 'conversion' | 'obligation' | 'transaction' | 'payout'; id: number }

/**
 * Set when a collaborator's own portal draws the chart. Its records are the
 * collaborator's own, so a name is never a link to a manager screen. A record
 * links where `link` says, or is plain text when it answers null.
 */
export interface RecordFlowPortal {
  link: (type: PortalTarget['type'], id: number) => string | null
}

const PortalContext = createContext<RecordFlowPortal | null>(null)

/** The type and number, underlined at the foot of the card. It's the only link to the record. */
function RecordLink({ to, label, target }: { to: string; label: string; target: PortalTarget }) {
  const portal = useContext(PortalContext)

  if (portal) {
    const href = portal.link(target.type, target.id)
    if (href === null) return <span className="mt-1 flex justify-end whitespace-nowrap text-[11.5px] text-muted-foreground">{label}</span>
    to = href
  }

  return (
    <span className="mt-1 flex justify-end">
      <Link
        to={to}
        className="pointer-events-auto whitespace-nowrap rounded-sm text-[11.5px] text-muted-foreground underline decoration-muted-foreground/60 underline-offset-2 hover:text-foreground hover:decoration-current focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300"
      >
        {label}
      </Link>
    </span>
  )
}

function PersonLink({ name, to, kind, translate }: { name: string | null; to: string; kind: 'collaborator' | 'distributor'; translate: Translate }) {
  const portal = useContext(PortalContext)
  const label = kind === 'collaborator' ? linkedRecordName(name, 'collaborator', translate) : (name ?? '')

  if (!name || name.trim() === '' || portal) return <span>{label}</span>

  return (
    <Link
      to={to}
      className="pointer-events-auto text-foreground underline decoration-border underline-offset-2 hover:decoration-current focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300"
    >
      {label}
    </Link>
  )
}

/** A stop's note. Selecting it opens the activity drawer on that note. */
function NoteLink({ reason, record, text = reason.text, className = '' }: { reason: RecordChainReason; record: { type: RecordChainType; id: number }; text?: string; className?: string }) {
  const target = noteLinkTarget(reason, record)
  const classes = `pointer-events-auto mt-0.5 block text-foreground/85 underline decoration-dotted decoration-muted-foreground/40 underline-offset-[3px] [overflow-wrap:anywhere] hover:text-foreground hover:decoration-solid focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300 ${className}`

  if (target.samePage) {
    return (
      <a
        href={target.to}
        className={classes}
        data-note-link={reason.noteId}
        onClick={() => {
          // The hash is already there after the drawer was closed, so no change would fire.
          if (window.location.hash === target.to) window.dispatchEvent(new HashChangeEvent('hashchange'))
        }}
      >
        <Breakable text={text} />
      </a>
    )
  }

  return (
    <Link
      to={target.to}
      className={classes}
      data-note-link={reason.noteId}
      // A move between two records of one screen keeps the drawer mounted, and history moves fire no hash change.
      onClick={() => window.setTimeout(() => window.dispatchEvent(new HashChangeEvent('hashchange')), 0)}
    >
      <Breakable text={text} />
    </Link>
  )
}

/**
 * A record's name and number. In a collaborator's portal the record has the
 * name the portal gives it elsewhere: an obligation is a reward, a transaction
 * is a sale, and an opportunity is the visitor it tracks.
 */
function fullName(data: RecordNodeData, translate: Translate, own = false): string {
  switch (data.type) {
    case 'engagement':
      return fill(translate('Engagement #{id}'), { id: data.engagement.id })
    case 'opportunity':
      return fill(translate(own ? 'Visitor #{id}' : 'Opportunity #{id}'), { id: data.opportunity.id })
    case 'transaction':
      return fill(translate(own ? 'Sale #{id}' : 'Transaction #{id}'), { id: data.transaction.id })
    case 'conversion':
      return fill(translate('Conversion #{id}'), { id: data.conversion.id })
    case 'obligation':
      return fill(translate(own ? 'Reward #{id}' : 'Obligation #{id}'), { id: data.obligation.id })
    case 'payout':
      return fill(translate('Payout #{id}'), { id: data.payout.id })
    case 'refund':
      return refundWord(data.refund.kind, data.orderLeft, translate)
    case 'stop':
      return stopTitle(data.stop, translate)
  }
}

interface RecordCardProps {
  node: FlowViewNode<RecordNodeData>
  record: { type: RecordChainType; id: number }
  formatMoney: FormatMoney
  translate: Translate
}

/**
 * What a card says. The person or product reads first, money is the boldest
 * thing, and the record link comes last.
 */
function RecordCard({ node, record, formatMoney, translate }: RecordCardProps) {
  const portal = useContext(PortalContext)
  const { data } = node
  const amountClass = node.counted || node.current ? 'block text-[13px] font-semibold tracking-tight text-foreground' : 'block font-medium'
  const mainClass = node.counted || node.current ? 'block font-medium text-foreground [overflow-wrap:anywhere]' : 'block [overflow-wrap:anywhere]'
  const here = node.current ? <span className="block text-[11px] font-medium text-foreground">{translate("You're here")}</span> : null

  switch (data.type) {
    case 'engagement': {
      const { engagement, path, opportunityId } = data
      const ended = path.conversions.length === 0 && (engagement.status === 'expired' || engagement.status === 'cancelled')

      return (
        <>
          {here}
          <span className={mainClass}>
            <PersonLink name={engagement.collaborator.name} to={`/collaborators/${engagement.collaborator.id}/view`} kind="collaborator" translate={translate} />
            {engagement.via && (
              <>
                {' '}
                {translate('via')}{' '}
                {import.meta.env.FEATURE_DISTRIBUTORS ? (
                  <PersonLink name={engagement.via.name} to={`/distributors/${engagement.via.id}/view`} kind="distributor" translate={translate} />
                ) : (
                  engagement.via.name
                )}
              </>
            )}
          </span>
          {/* A collaborator's page never names a program (A164), and the server stops sending it. */}
          {portal === null && engagement.program && <span className="block text-muted-foreground [overflow-wrap:anywhere]">{linkedRecordName(engagement.program.name, 'program', translate)}</span>}
          <span className="block text-muted-foreground [overflow-wrap:anywhere]">
            {engagement.couponCode ? fill(translate('Code {code}'), { code: engagement.couponCode }) : fill(translate(portal ? 'Visitor #{id}' : 'Opportunity #{id}'), { id: opportunityId })}
          </span>
          {ended && <Status line={{ icon: Ban, text: translate('Ended') }} />}
          <RecordLink target={{ type: 'engagement', id: engagement.id }} to={ROUTES.engagement(engagement.id)} label={fullName(data, translate, portal !== null)} />
        </>
      )
    }
    case 'opportunity': {
      const { opportunity } = data
      const inactive = opportunity.status !== '' && opportunity.status !== 'active'

      return (
        <>
          <span className="block font-medium">{translate('A tracked visitor')}</span>
          {opportunity.dateCreated && <span className="block text-muted-foreground">{fill(translate('First seen {date}'), { date: formatDate(opportunity.dateCreated) })}</span>}
          {inactive && <Status line={{ icon: Ban, text: translate(statusWord(opportunity.status)) }} />}
          {/* An opportunity has no screen of its own, so its name has nowhere to go. */}
          <span className="mt-1 flex justify-end whitespace-nowrap text-[11.5px] text-muted-foreground">{fullName(data, translate, portal !== null)}</span>
        </>
      )
    }
    case 'transaction': {
      const { transaction } = data
      const name = transaction.name
        ? transaction.moreLines
          ? fill(translate('{name} and {count} more'), { name: transaction.name, count: transaction.moreLines })
          : transaction.name
        : null

      return (
        <>
          {here}
          {name && <span className={mainClass}>{name}</span>}
          {transaction.amount != null && <span className={amountClass}>{formatMoney(transaction.amount, transaction.currency)}</span>}
          {transaction.refunded === 'whole' && <Status line={{ icon: Undo2, text: orderEndStatus(transaction.orderEnd, translate) }} />}
          {transaction.refunded === 'part' && <Status line={{ icon: Undo2, text: translate('Partly refunded') }} />}
          {transaction.renewalOf != null && !transaction.refunded && <Status line={{ icon: Repeat, text: translate('Renewal') }} />}
          {transaction.status !== 'complete' && !transaction.refunded && <Status line={{ icon: Clock, text: translate(statusWord(transaction.status)) }} />}
          <RecordLink target={{ type: 'transaction', id: transaction.id }} to={ROUTES.transaction(transaction.id)} label={fullName(data, translate, portal !== null)} />
        </>
      )
    }
    case 'refund':
      return (
        <>
          <span className="block min-h-[22px] font-semibold">{refundWord(data.refund.kind, data.orderLeft, translate)}</span>
          <span className={amountClass}>{formatMoney(data.refund.value, data.refund.currency)}</span>
          <span className="block text-muted-foreground">
            {data.whole ? translate('Whole order') : translate('Part of the order')}
            {data.refund.dateRefunded ? `, ${formatDate(data.refund.dateRefunded)}` : ''}
          </span>
        </>
      )
    case 'conversion':
      return (
        <>
          {here}
          <span className={mainClass}>
            {data.renews !== null ? fill(translate('Renews #{id}'), { id: data.renews }) : linkedRecordName(data.name, 'collaborator', translate)}
          </span>
          <Status line={conversionStatus(data.conversion, translate)} />
          {data.conversion.manualReason && <NoteLink reason={data.conversion.manualReason} record={record} className={TWO_LINES} />}
          <RecordLink target={{ type: 'conversion', id: data.conversion.id }} to={ROUTES.conversion(data.conversion.id)} label={fullName(data, translate, portal !== null)} />
        </>
      )
    case 'obligation':
      return (
        <>
          {here}
          {data.replaces !== null && <span className="block text-[11px] text-muted-foreground">{fill(translate(portal ? 'Replaces reward #{id}' : 'Replaces obligation #{id}'), { id: data.replaces })}</span>}
          {data.obligation.value !== undefined && <span className={amountClass}>{formatMoney(data.obligation.value, data.obligation.currency)}</span>}
          <Status line={obligationStatus(data.obligation.status, data.paid, translate)} />
          {data.note && <NoteLink reason={data.note} record={record} />}
          <RecordLink target={{ type: 'obligation', id: data.obligation.id }} to={ROUTES.obligation(data.obligation.id)} label={fullName(data, translate, portal !== null)} />
        </>
      )
    case 'payout': {
      const { payout } = data

      return (
        <>
          {here}
          <span className={amountClass}>{formatMoney(payout.value, payout.currency)}</span>
          <Status line={payoutStatus(payout.status, Boolean(payout.waitingReason), translate)} />
          {payout.status === 'failed' && portal === null &&
            (payout.failureNote ? (
              <NoteLink reason={payout.failureNote} record={record} text={failureWords(payout.failureReason) || payout.failureNote.text} className={TWO_LINES} />
            ) : (
              <span className={`mt-0.5 text-foreground [overflow-wrap:anywhere] ${TWO_LINES}`}>{failureWords(payout.failureReason) || translate('No reason was recorded for this failure.')}</span>
            ))}
          {payout.waitingReason && (
            <span className="mt-0.5 block text-foreground [overflow-wrap:anywhere]">
              {waitingSentence(data.collaborator, payout.waitingReason, translate, portal !== null)}
            </span>
          )}
          {data.holdsMore && <span className="mt-0.5 block text-muted-foreground">{translate('Also holds other rewards')}</span>}
          <RecordLink target={{ type: 'payout', id: payout.id }} to={`/fulfillments/${payout.fulfillmentId}`} label={fullName(data, translate, portal !== null)} />
        </>
      )
    }
    case 'stop':
      return (
        <>
          <span className="flex min-h-[22px] items-center gap-[5px] font-semibold">
            <Ban className="h-3 w-3 flex-none" aria-hidden="true" />
            <span>{stopTitle(data.stop, translate)}</span>
          </span>
          {data.reason ? (
            <NoteLink reason={data.reason} record={record} className={FOUR_LINES} />
          ) : (
            <span className="mt-0.5 block [overflow-wrap:anywhere]">{stopFallback(data, translate)}</span>
          )}
        </>
      )
  }
}

/** The words of a fold, by what it folded. */
function foldLabel(fold: FlowFoldNode<RecordNodeData>, translate: Translate): string {
  const count = fold.members.length
  const first = fold.members[0]?.data

  switch (first?.type) {
    case 'engagement':
      return fill(translate('{count} more engagements'), { count })
    case 'transaction':
      return fill(translate('{count} more sales'), { count })
    case 'conversion':
      return fill(translate('{count} more conversions'), { count })
    case 'obligation':
      return fill(translate('{count} more rewards'), { count })
    case 'stop':
      return fill(translate('{count} more that earned nothing'), { count })
    default:
      return fill(translate('{count} more records'), { count })
  }
}

function FoldCard({ fold, translate }: { fold: FlowFoldNode<RecordNodeData>; translate: Translate }) {
  const members = fold.members.map((member) => member.data)
  const names = members.flatMap((data) => (data.type === 'engagement' ? [linkedRecordName(data.engagement.collaborator.name, 'collaborator', translate)] : []))
  const reasons = [...new Set(members.flatMap((data) => (data.type !== 'stop' ? [] : data.reason ? [data.reason.text] : data.notCredited ? [notCreditedWords(data, translate)] : [])))]

  return (
    <>
      <span className="flex min-h-[22px] items-center font-semibold">{foldLabel(fold, translate)}</span>
      {names.length > 0 && <span className="block [overflow-wrap:anywhere]">{names.join(', ')}</span>}
      {reasons.length === 1 && <span className="mt-0.5 block text-foreground/85 [overflow-wrap:anywhere]">{reasons[0]}</span>}
      <span className="block">{translate('Select to show them')}</span>
    </>
  )
}

/** Ends a note with a period when it has none, so the caption's next sentence starts clean. */
function sentence(text: string): string {
  return /[.!?]$/.test(text.trim()) ? text : `${text}.`
}

function waitingSentence(collaborator: string | null, reason: string, translate: Translate, own = false): string {
  return translate('Waiting for %1$s to set up %2$s')
    .replace('%1$s', own ? translate('you') : linkedRecordName(collaborator, 'collaborator', translate))
    .replace('%2$s', waitingMethodName(reason))
}

/** The caption's sentence about one place a route stops. */
function StopWords({ node, translate }: { node: FlowViewEntry<RecordNodeData>; translate: Translate }) {
  const portal = useContext(PortalContext)

  if (node.fold) return <b className="font-semibold text-foreground">{foldLabel(node, translate)}</b>

  const { data } = node
  const title = <b className="font-semibold text-foreground">{fullName(data, translate, portal !== null)}</b>

  switch (data.type) {
    case 'stop':
      return (
        <>
          {title}. {sentence(data.reason?.text ?? stopFallback(data, translate))}
        </>
      )
    case 'payout': {
      const status = payoutStatus(data.payout.status, Boolean(data.payout.waitingReason), translate).text.toLowerCase()
      return (
        <>
          {title}, {status}.
        </>
      )
    }
    case 'obligation':
      return (
        <>
          {title}, {obligationStatus(data.obligation.status, data.paid, translate).text.toLowerCase()}.
        </>
      )
    case 'conversion':
      return (
        <>
          {title}, {conversionStatus(data.conversion, translate).text.toLowerCase()}.
        </>
      )
    default:
      return <>{title}.</>
  }
}

function Caption({ caption, translate }: { caption: FlowGraphCaption<RecordNodeData>; translate: Translate }) {
  const portal = useContext(PortalContext)
  const nameOf = (id: string): string => {
    const node = caption.node(id)
    if (!node) return ''
    return (node.fold ? foldLabel(node, translate) : fullName(node.data, translate, portal !== null)).toLowerCase()
  }
  const starts = [...new Set(caption.paths.map((path) => nameOf(path.ids[0])))]
  const leaves = [...new Set(caption.paths.map((path) => path.ids[path.ids.length - 1]))]
  const opening =
    caption.paths.length > 1
      ? caption.paths.every((path) => path.counted)
        ? fill(translate('Traced {count} paths that counted, from {starts}.'), { count: caption.paths.length, starts: starts.join(translate(' and ')) })
        : fill(translate('Traced {count} paths, from {starts}.'), { count: caption.paths.length, starts: starts.join(translate(' and ')) })
      : fill(translate('Traced the path from {start}.'), { start: starts[0] })

  return (
    <>
      {opening} {translate('It stops at')}{' '}
      {leaves.map((id, index) => {
        const node = caption.node(id)
        return (
          <span key={id}>
            {index > 0 && ` ${translate('It also stops at')} `}
            {node && <StopWords node={node} translate={translate} />}
          </span>
        )
      })}{' '}
      {caption.isCurrent || !caption.current
        ? translate('Select another record to trace its path.')
        : fill(translate('Press Escape or select it again to go back to {record}.'), { record: nameOf(caption.current.id) })}
    </>
  )
}

/** The notes about a sale that earned nothing or engagements that ended, which a stop's note covers. */
const SAYS_WHAT_A_STOP_SAYS = /^(sale_earned_nothing_|engagements_expired_by_conversion)/

interface RecordFlowChartViewProps {
  recordType: RecordChainType
  recordId: number
  chains: RecordChain[]
  /** The sale the screen is about. */
  scopeTransactionId?: number | null
  /** True when the record sits on more opportunities than the chart draws. */
  moreOpportunities?: boolean
  /** Set when the obligation on the screen was replaced after a partial refund. */
  replaced?: { id: number; replacedBy: number } | null
  /** Set when the sale on the screen has no path, so the chart says why. */
  emptySale?: RecordChainEmptySale | null
  /** Set when a collaborator's own portal draws the chart. */
  portal?: RecordFlowPortal
}

/**
 * The chart itself, drawn from a chain already read. The panel below reads it.
 */
export function RecordFlowChartView({
  recordType,
  recordId,
  chains,
  scopeTransactionId = null,
  moreOpportunities = false,
  replaced = null,
  emptySale = null,
  portal,
}: RecordFlowChartViewProps) {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()
  const record = useMemo(() => ({ type: recordType, id: recordId }), [recordType, recordId])
  const graph = useMemo(() => buildRecordGraph(chains, record, { scopeTransactionId, replaced, emptySale }), [chains, record, scopeTransactionId, replaced, emptySale])

  if (graph.model.nodes.length === 0) {
    return <p className="text-sm text-muted-foreground">{translate('No engagement is linked to this record yet.')}</p>
  }

  const capped = chains.filter((chain) => chain.capped)
  // A stop's note already says why a sale earned nothing, so another note saying so adds nothing beneath it.
  const stopNotes = graph.model.nodes.some((node) => node.data.type === 'stop' && node.data.reason)
  const looseReasons = stopNotes ? graph.looseReasons.filter((reason) => !SAYS_WHAT_A_STOP_SAYS.test(reason.key)) : graph.looseReasons

  return (
    <PortalContext.Provider value={portal ?? null}>
    <div>
      <FlowGraph
        model={graph.model}
        current={graph.current}
        renderNode={(node) => <RecordCard node={node} record={record} formatMoney={formatMoney} translate={translate} />}
        renderFold={(fold) => <FoldCard fold={fold} translate={translate} />}
        nodeLabel={(node) =>
          node.fold
            ? fill(translate('Show {label}'), { label: foldLabel(node, translate) })
            : fill(translate('Trace the path through {record}'), { record: fullName(node.data, translate, Boolean(portal)).toLowerCase() })
        }
        // The stop card already says all there is to say about a sale nothing came of.
        renderCaption={(caption) => (emptySale ? null : <Caption caption={caption} translate={translate} />)}
        labels={{
          counted: translate('Counted'),
          notCounted: emptySale ? undefined : translate("Didn't count"),
          dotted: translate('Renewal or refund'),
          foldAgain: translate("Fold the branches that didn't count"),
          chart: translate('Record flow chart'),
        }}
      />
      {looseReasons.map((reason) => (
        <p key={reason.noteId} className="mt-1.5 text-xs text-muted-foreground" data-reason="other">
          {(reason.records ?? []).length > 0 ? <NoteLink reason={reason} record={record} /> : reason.text}
        </p>
      ))}
      {capped.map((chain) => (
        <p key={chain.opportunity.id} className="mt-1.5 text-xs text-muted-foreground">
          {fill(translate('Showing {shown} of {total} engagements.'), { shown: chain.paths.length, total: chain.engagementTotal })}
          {chain.salesLeftOut > 0 && (
            <>
              {' '}
              {chain.salesLeftOut === 1
                ? translate('1 engagement with a sale is not shown.')
                : fill(translate('{count} engagements with a sale are not shown.'), { count: chain.salesLeftOut })}
            </>
          )}
        </p>
      ))}
      {moreOpportunities && <p className="mt-1.5 text-xs text-muted-foreground">{translate('This record sits on more opportunities than the chart shows.')}</p>}
    </div>
    </PortalContext.Provider>
  )
}

/** The title, by what the record on the screen is. */
function chartTitle(recordType: RecordChainType, aboutSale: boolean, translate: Translate): string {
  if (recordType === 'obligation') return translate('How this reward was decided')
  return aboutSale ? translate('How this sale was decided') : translate("What this visitor's engagements led to")
}

/** The sentence under the title: what the chain came to. */
function chartSummary(chains: RecordChain[], scope: number | null, formatMoney: FormatMoney, translate: Translate): string | null {
  if (chains.length === 0) return null

  const sentences: string[] = []

  chains.forEach((chain) => {
    const winners = chain.paths.filter((path) => path.state === 'won')

    // One person who won twice on a sale reads as one sentence with the sum.
    const earned = new Map<string, { name: string; value: number; currency: string | undefined; settled: boolean; sales: Set<number | null> }>()
    const named = new Set<string>()

    winners.forEach((path) => {
      const name = linkedRecordName(path.engagement.collaborator.name, 'collaborator', translate)
      // The rewards this screen is about. A family's other sales are on the chart, and aren't what this sale earned.
      const won = path.conversions.filter((conversion) => conversion.won && (scope === null || conversion.transactionId === scope))
      const rewards = path.obligations.filter((obligation) => obligation.value !== undefined && won.some((conversion) => conversion.obligationId === obligation.id))

      if (rewards.length === 0) {
        named.add(name)
        return
      }

      rewards.forEach((reward) => {
        const settled = reward.status === 'approved' || reward.status === 'complete'
        const key = `${path.engagement.collaborator.id}:${settled}:${reward.currency}`
        const sale = won.find((conversion) => conversion.obligationId === reward.id)?.transactionId ?? null
        const seen = earned.get(key)

        if (seen) {
          seen.value += reward.value ?? 0
          seen.sales.add(sale)
        } else {
          earned.set(key, { name, value: reward.value ?? 0, currency: reward.currency, settled, sales: new Set([sale]) })
        }
      })
    })

    ;[...earned.values()].slice(0, 2).forEach(({ name, value, currency, settled, sales }) => {
      const amount = formatMoney(value, currency)
      const several = sales.size > 1
      sentences.push(
        settled
          ? fill(several ? translate('{name} earned {amount} from these sales.') : translate('{name} earned {amount} from this sale.'), { name, amount })
          : fill(several ? translate('{name} stands to earn {amount} from these sales, once they are approved.') : translate('{name} stands to earn {amount} from this sale, once it is approved.'), { name, amount }),
      )
    })
    ;[...named].slice(0, 2).forEach((name) => sentences.push(fill(translate('{name} won this sale.'), { name })))

    if (chain.outcome === 'reversed') sentences.push(endingSummary(chain.ending, chainOrderEnd(chain), translate))
    if (chain.outcome === 'open') sentences.push(translate('No engagement has won yet.'))
    if (chain.outcome === 'none') sentences.push(translate('No engagement won this sale.'))
  })

  return sentences.length > 0 ? [...new Set(sentences)].join(' ') : null
}

interface RecordFlowChartProps {
  recordType: RecordChainType
  recordId: number
  className?: string
  /** Hands the screen what was read, so it needn't read it again. */
  onRead?: (response: RecordChainResponse) => void
}

interface ReadyState {
  status: 'ready'
  chains: RecordChain[]
  more: boolean
  scope: number | null
  replaced: { id: number; replacedBy: number } | null
  emptySale: RecordChainEmptySale | null
}

/**
 * The card the record screens show: one connected graph of the chain behind
 * this record, with its own route traced when it loads. Other cards trace their
 * routes when selected, and only the links inside a card leave the screen.
 *
 * A transaction, conversion or obligation screen is about one sale, so the
 * chart tells how that sale was decided. An engagement screen is about the
 * visitor.
 *
 * A sale with no path still draws: the sale, its opportunity when it has one,
 * and a stop that says what can be established about why nothing came of it.
 *
 * A collaborator session, or a record the server does not find, shows nothing.
 */
export function RecordFlowChart({ recordType, recordId, className, onRead }: RecordFlowChartProps) {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()
  const [state, setState] = useState<{ status: 'loading' } | { status: 'hidden' } | { status: 'error' } | ReadyState>({ status: 'loading' })
  const onReadRef = useRef(onRead)
  onReadRef.current = onRead

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading' })

    recordChainApi
      .get(recordType, recordId)
      .then((response) => {
        if (!cancelled) {
          setState({
            status: 'ready',
            chains: response.chains ?? [],
            more: Boolean(response.capped),
            replaced: response.replacedObligation ?? null,
            scope: response.scopeTransactionId ?? null,
            emptySale: response.emptySale ?? null,
          })
          onReadRef.current?.(response)
        }
      })
      .catch((error: unknown) => {
        if (cancelled) return
        const refused = error instanceof ApiRequestError && (error.status === 403 || error.status === 404)
        setState({ status: refused ? 'hidden' : 'error' })
      })

    return () => {
      cancelled = true
    }
  }, [recordType, recordId])

  if (state.status === 'hidden') return null

  // Until the chart is read, a screen about a sale expects a sale. A lead has none, which the reply then says.
  const aboutSale = state.status === 'ready' ? state.scope !== null : recordType !== 'engagement'
  // The stop on a sale nothing came of says it all, so nothing above the chart repeats it.
  const summary = state.status === 'ready' && !state.emptySale ? chartSummary(state.chains, state.scope, formatMoney, translate) : null

  return (
    <Card className={className} data-testid="record-flow-chart">
      <CardHeader className="pb-3">
        <CardTitle className="text-base">
          {chartTitle(recordType, aboutSale, translate)}
          <HelpTooltip topic="record-flow-chart" />
        </CardTitle>
        {summary && <CardDescription className="max-w-[62ch]">{summary}</CardDescription>}
      </CardHeader>
      <CardContent>
        {state.status === 'loading' && (
          <div className="flex items-center justify-center py-4">
            <LoadingSpinner />
          </div>
        )}
        {state.status === 'error' && <p className="text-sm text-muted-foreground">{translate("The chart couldn't be loaded.")}</p>}
        {state.status === 'ready' && (
          <RecordFlowChartView
            recordType={recordType}
            recordId={recordId}
            chains={state.chains}
            scopeTransactionId={state.scope}
            moreOpportunities={state.more}
            replaced={state.replaced}
            emptySale={state.emptySale}
          />
        )}
      </CardContent>
    </Card>
  )
}
