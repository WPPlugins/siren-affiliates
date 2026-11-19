import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@service/components/ui/card'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { supports } from '@core/constants/features'
import { Link } from '@service/components/Link'
import { HelpTooltip } from '@service/components/help'
import { BlockFlowGraph, type FlowPath, type FlowViewNode } from '@service/components/flow-graph'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { usePlatform } from '@service/contexts/platform'
import { ApiRequestError } from '@service/api/client'
import { useTranslation } from '@service/i18n'
import { conditionLabels, distributorCardLines } from '@service/utils/distributor-bonus-words'
import { cn } from '@service/components/lib/utils'
import { buildEventGraph, groupPaths, ruleWord, type CantPayReason, type EventChartDistributor, type EventChartReward, type EventGraph, type EventNodeData } from './event-graph'
import { PER_EVENT, readEventChart, type EventChartData, type EventChartSubject } from './read-event-chart'

type Translate = (text: string) => string
type TranslatePlural = (singular: string, plural: string, count: number) => string
type FormatMoney = (amount: number | string | null | undefined, code?: string | null, fallback?: string) => string

/** Fills `{name}` placeholders, so a sentence is translated whole and not built from pieces. */
function fill(template: string, values: Record<string, string | number>): string {
  return template.replace(/\{(\w+)\}/g, (match, name: string) => (name in values ? String(values[name]) : match))
}

function rewardWords(reward: EventChartReward, formatMoney: FormatMoney, translate: Translate): string {
  switch (reward.kind) {
    case 'percent':
      return fill(translate('{percent}% of each sale'), { percent: reward.percent })
    case 'perSale':
      return fill(translate('{amount} per sale'), { amount: formatMoney(reward.amount, reward.units) })
    case 'perProduct':
      return fill(translate('{amount} per product'), { amount: formatMoney(reward.amount, reward.units) })
    case 'perLead':
      return fill(translate('{amount} per lead'), { amount: formatMoney(reward.amount, reward.units) })
  }
}

/** Why a program pays no one, as a sentence on its own card. */
function whySentence(why: CantPayReason, translate: Translate): string {
  switch (why) {
    case 'inactive':
      return translate('Inactive, so it pays no one')
    case 'draft':
      return translate('Still a draft, so it pays no one')
    case 'trashed':
      return translate('In the trash, so it pays no one')
    case 'no_one_enrolled':
      return translate('No one enrolled, so it pays no one')
    case 'no_events':
      return translate('No trigger events, so it pays no one')
  }
}

/** Why a program pays no one, as a few words in a list of them. */
function whyWords(why: CantPayReason, translate: Translate): string {
  switch (why) {
    case 'inactive':
      return translate('inactive')
    case 'draft':
      return translate('still a draft')
    case 'trashed':
      return translate('in the trash')
    case 'no_one_enrolled':
      return translate('no one enrolled')
    case 'no_events':
      return translate('no trigger events')
  }
}

function enrolledWords(count: number, boundToGroup: boolean | undefined, translate: Translate): string {
  if (count <= 0 && boundToGroup) return translate('Enrolled through a collaborator group')
  return fill(translate('{count} enrolled'), { count })
}

/** How many names a list on a card spells out before it counts the rest. */
const NAMES_SHOWN = 4

/** Names and reasons as one sentence, such as "Holiday Program, inactive and Early Access, no one enrolled". */
function listWords(items: string[], translate: Translate): string {
  const shown = items.slice(0, NAMES_SHOWN)
  const more = items.length - shown.length

  if (more > 0) return fill(translate('{names} and {count} more'), { names: shown.join(', '), count: more })
  if (shown.length < 2) return shown.join('')
  return fill(translate('{names} and {last}'), { names: shown.slice(0, -1).join(', '), last: shown[shown.length - 1] })
}

/**
 * What a distributor's card says under its name: what it pays or pools, then
 * who keeps it, the same for the record and for every other distributor.
 */
function distributorLines(distributor: EventChartDistributor, formatMoney: FormatMoney, translate: Translate, translatePlural: TranslatePlural): string[] {
  return distributorCardLines(
    {
      kind: distributor.kind ?? 'shared',
      poolSource: distributor.poolSource,
      poolPercent: distributor.poolPercent,
      split: distributor.split,
      metrics: distributor.metrics,
      scoresMoney: distributor.scoresMoney,
    },
    { translate, translatePlural, formatMoney: (amount) => formatMoney(amount, distributor.units) },
  )
}

/** Who a distributor pays: a lead such as "Only in a month with", then one line per condition. */
function conditionLines(distributor: EventChartDistributor, formatMoney: FormatMoney, translate: Translate, translatePlural: TranslatePlural) {
  return conditionLabels(
    distributor.conditions,
    distributor.scoresMoney,
    { translate, translatePlural, formatMoney: (amount) => formatMoney(amount, distributor.units) },
    { period: distributor.period, triggerNoun: distributor.triggerNoun },
  )
}

/** The type and number, underlined at the foot of a card. It's the only link to the record. */
function RecordLink({ to, label }: { to: string; label: string }) {
  return (
    <Link
      to={to}
      className="pointer-events-auto ml-auto whitespace-nowrap rounded-sm text-right text-[11.5px] text-muted-foreground underline decoration-muted-foreground/60 underline-offset-2 hover:text-foreground hover:decoration-current focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300"
    >
      {label}
    </Link>
  )
}

function CardFoot({ children }: { children: ReactNode }) {
  return <span className="mt-1 flex justify-end">{children}</span>
}

/** A small rounded tag on the left of a card's foot, such as "Preview" or "Personal bonus". */
const PILL = 'whitespace-nowrap rounded-full border border-muted-foreground/40 px-2 text-[11.5px] text-muted-foreground'

const MAIN = 'block font-semibold [overflow-wrap:anywhere]'
const LINE = 'block text-muted-foreground [overflow-wrap:anywhere]'

interface EventCardProps {
  data: EventNodeData
  ownLines?: string[]
  /** The one event this chart is about, whose card has nowhere else to go. */
  focusEvent?: string
  /** The currency the chart's own distributor scores in, when its scores are money. An event card then reads its value as money. */
  moneyUnits?: string | null
  formatMoney: FormatMoney
  translate: Translate
  translatePlural: TranslatePlural
}

/** What a card says. No card names a person. */
function EventCard({ data, ownLines, focusEvent, moneyUnits, formatMoney, translate, translatePlural }: EventCardProps) {
  switch (data.type) {
    case 'event': {
      const label = fill(translate('Event #{id}'), { id: data.event.type })

      return (
        <>
          <span className={MAIN}>{data.event.name}</span>
          {data.event.points != null && (
            <span className={LINE}>
              {moneyUnits !== undefined
                ? fill(translate('Adds {amount} each time'), { amount: formatMoney(data.event.points, moneyUnits) })
                : fill(translatePlural('Adds {count} point each time', 'Adds {count} points each time', data.event.points), { count: data.event.points })}
            </span>
          )}
          <CardFoot>
            {supports.engagements && data.event.type !== focusEvent ? (
              <RecordLink to={`/events/${encodeURIComponent(data.event.type)}`} label={label} />
            ) : (
              <span className="text-right text-[11.5px] text-muted-foreground [overflow-wrap:anywhere]">{label}</span>
            )}
          </CardFoot>
        </>
      )
    }
    case 'program': {
      const { program, why, own } = data

      return (
        <>
          <span className={MAIN}>{program.name}</span>
          {own && ownLines?.map((line) => <span key={line} className={LINE}>{line}</span>)}
          {!(own && ownLines) && program.reward && <span className={LINE}>{rewardWords(program.reward, formatMoney, translate)}</span>}
          {why ? <span className={LINE}>{whySentence(why, translate)}</span> : <span className={LINE}>{enrolledWords(program.enrolled, program.boundToGroup, translate)}</span>}
          <CardFoot>
            {program.preview ? (
              <span className={PILL}>{translate('Preview')}</span>
            ) : (
              <RecordLink to={`/programs/${program.id}/view`} label={fill(translate('Program #{id}'), { id: program.id })} />
            )}
          </CardFoot>
        </>
      )
    }
    case 'distributor': {
      const { distributor, own } = data

      return (
        <>
          <span className={cn(MAIN, '[text-wrap:balance]')}>{distributor.name}</span>
          {distributorLines(distributor, formatMoney, translate, translatePlural).map((line) => (
            <span key={line} className={LINE}>
              {line}
            </span>
          ))}
          {own && distributor.status !== 'active' && <span className={LINE}>{translate('Inactive, so it adds no points')}</span>}
          <span className="mt-1 flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
            <span className={PILL}>{distributor.kind === 'personal' ? translate('Personal bonus') : translate('Shared pool')}</span>
            {import.meta.env.FEATURE_DISTRIBUTORS && <RecordLink to={`/distributors/${distributor.id}/view`} label={fill(translate('Distributor #{id}'), { id: distributor.id })} />}
          </span>
        </>
      )
    }
    case 'conditions': {
      const { lead, lines } = conditionLines(data.distributor, formatMoney, translate, translatePlural)

      return (
        <>
          <span className="block text-muted-foreground">{lead}</span>
          {lines.map((line) => (
            <span key={line} className="block font-medium text-foreground [overflow-wrap:anywhere]">
              {line}
            </span>
          ))}
        </>
      )
    }
    case 'cantPay':
      return (
        <>
          <span className={MAIN}>{fill(translatePlural("{count} program can't pay", "{count} programs can't pay", data.programs.length), { count: data.programs.length })}</span>
          <span className={LINE}>{listWords(data.programs.map(({ program, why }) => `${program.name}, ${whyWords(why, translate)}`), translate)}</span>
          <CardFoot>
            <RecordLink to="/programs" label={translate('Program list')} />
          </CardFoot>
        </>
      )
    case 'end':
      return (
        <>
          <span className={MAIN}>{translate('Can pay on the same sale')}</span>
          <span className={LINE}>
            {data.hasGroups ? translate('If someone is enrolled: one from each group, and each program outside a group') : translate('If someone is enrolled: each of these programs')}
          </span>
        </>
      )
  }
}

function cardName(data: EventNodeData, translate: Translate): string {
  switch (data.type) {
    case 'event':
      return data.event.name
    case 'program':
      return data.program.name
    case 'distributor':
      return data.distributor.name
    case 'conditions':
      return fill(translate('who {name} pays'), { name: data.distributor.name })
    case 'cantPay':
      return translate("the programs that can't pay")
    case 'end':
      return translate('Can pay on the same sale')
  }
}

function boxRule(sorter: string, translate: Translate): string {
  const rule = ruleWord(sorter)
  if (rule === 'newest') return translate('One pays, newest wins')
  if (rule === 'oldest') return translate('One pays, oldest wins')
  return translate('One pays')
}

export interface EventChartProps {
  subject: EventChartSubject
  /** Facts about the record for its own card, such as what a program pays. A distributor's card works out its own. */
  ownLines?: string[]
  className?: string
}

interface Copy {
  title: string
  description: string
  empty: string
}

function subjectName(subject: EventChartSubject, data: EventChartData | null): string {
  switch (subject.kind) {
    case 'program':
      return subject.program.name
    case 'distributor':
      return subject.distributor.name
    case 'group':
      return subject.group.name
    case 'event':
      return data?.events[0]?.name ?? subject.type
    case 'preview':
      return subject.program.name
  }
}

function copyFor(subject: EventChartSubject, graph: EventGraph | null, data: EventChartData | null, translate: Translate): Copy {
  const copy = baseCopyFor(subject, graph, data, translate)
  // A distributor's own description says how its lines work.
  if (!graph?.feeds || subject.kind === 'distributor') return copy

  const extra = [translate("A dashed line adds a program's sales to a distributor."), ...(hasConditionsOn(graph) ? [translate('The words on a dashed line say who the distributor pays.')] : [])]

  return { ...copy, description: [copy.description, ...extra].join(' ') }
}

/** Whether a label on the chart says who a distributor pays. */
function hasConditionsOn(graph: EventGraph | null): boolean {
  return graph?.model.nodes.some((node) => node.data.type === 'conditions') ?? false
}

function baseCopyFor(subject: EventChartSubject, graph: EventGraph | null, data: EventChartData | null, translate: Translate): Copy {
  const name = subjectName(subject, data)
  const hasGroups = (graph?.boxes.length ?? 0) > 0

  switch (subject.kind) {
    case 'program':
    case 'preview':
      return {
        title: fill(translate('What {name} shares its events with'), { name }),
        description: hasGroups
          ? translate('Each line goes to something that uses that event. Someone enrolled in several earns from each, but a group sends one line to the end, because only one of its programs pays.')
          : translate('Each line goes to something that uses that event. Someone enrolled in several earns from each.'),
        empty: fill(translate('{name} has no trigger events, so it has no chart.'), { name }),
      }
    case 'distributor':
      return {
        title: fill(translate('Where {name} gets its points'), { name }),
        description: [
          translate('Each line starts at an event. Solid lines go to programs that pay on it. Dashed lines add to a distributor.'),
          ...(hasConditionsOn(graph) ? [translate('The words on a dashed line say who the distributor pays.')] : []),
          ...(hasGroups ? [translate('A group sends one line to the end, because only one of its programs pays.')] : []),
        ].join(' '),
        empty: fill(translate('No events add points to {name}, so it has no chart.'), { name }),
      }
    case 'group':
      return {
        title: fill(translate('The events {name} uses'), { name }),
        description: translate('Each line goes to something that uses that event. A group sends one line to the end, because only one of its programs pays.'),
        empty:
          graph?.empty === 'group_no_programs' || (subject.group.programIds?.length ?? 0) === 0
            ? fill(translate('{name} has no programs, so it uses no events and has no chart.'), { name })
            : fill(translate('No program in {name} has a trigger event, so it has no chart.'), { name }),
      }
    case 'event':
      return {
        title: fill(translate('What uses {name}'), { name }),
        description: hasGroups
          ? translate('Each line goes to something that uses this event. A group sends one line to the end, because only one of its programs pays.')
          : translate('Each line goes to something that uses this event.'),
        empty: fill(translate('Nothing uses {name}, so it has no chart.'), { name }),
      }
  }
}

/** What identifies a read, so a screen that re-renders doesn't read again. */
function subjectKey(subject: EventChartSubject): string {
  switch (subject.kind) {
    case 'program':
      return `program:${subject.program.id}:${subject.program.status}:${subject.program.collaboratorCount}:${(subject.program.engagementTypes ?? []).map((row) => row.type).join()}`
    case 'distributor':
      return `distributor:${subject.distributor.id}:${subject.distributor.status}:${JSON.stringify(subject.distributor.engagementTypes ?? [])}:${subject.distributor.distributionPoolResolver ?? ''}:${subject.distributor.distributionResolver ?? ''}:${subject.distributor.revenuePercentage ?? ''}:${(subject.distributor.schedule ?? []).join()}:${JSON.stringify(subject.distributor.conditions ?? [])}:${JSON.stringify(subject.distributor.saleMetricLimits ?? null)}`
    case 'group':
      return `group:${subject.group.id}:${subject.group.sorter}:${(subject.group.programIds ?? []).join()}`
    case 'event':
      return `event:${subject.type}`
    case 'preview':
      return `preview:${JSON.stringify(subject.program)}`
  }
}

/**
 * One connected graph of the events a record uses and everything else that uses
 * them. It starts from the events, so every card hangs off one, and everything that
 * can pay joins at one end card. It takes a program, a distributor, a program group
 * or one event, and says why when there is nothing to draw.
 *
 * It shows what the chart can read: what uses each event, who is enrolled and each
 * program's status. It shows no money or counts from past sales, because nothing
 * reads those per event.
 */
export function EventChart({ subject, ownLines, className }: EventChartProps) {
  const { translate, translatePlural } = useTranslation()
  const { formatMoney } = useMoneyFormatter()
  const { planAllows } = usePlatform()
  const access = { distributors: planAllows('distributors'), programGroups: planAllows('program-groups') }
  const [state, setState] = useState<{ status: 'loading' } | { status: 'hidden' } | { status: 'error' } | { status: 'ready'; data: EventChartData }>({ status: 'loading' })
  const key = subjectKey(subject)

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading' })

    readEventChart(subject, access)
      .then((data) => {
        if (!cancelled) setState({ status: 'ready', data })
      })
      .catch((error: unknown) => {
        if (cancelled) return
        const refused = error instanceof ApiRequestError && (error.status === 403 || error.status === 404)
        setState({ status: refused ? 'hidden' : 'error' })
      })

    return () => {
      cancelled = true
    }
    // `key` says when the subject's facts changed. The object itself is new on every render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, access.distributors, access.programGroups])

  const data = state.status === 'ready' ? state.data : null
  const graph = useMemo(() => (data ? buildEventGraph(data) : null), [data])
  const copy = copyFor(subject, graph, data, translate)
  // An event card reads the value a distributor's metric adds, as money when the chart's own distributor scores money.
  const ownDistributor = subject.kind === 'distributor' ? data?.distributors.find((item) => item.id === subject.distributor.id) : undefined
  const moneyUnits = ownDistributor?.scoresMoney === true ? (ownDistributor.units ?? null) : undefined
  const focusPrograms = graph?.focusPrograms
  const currentPaths = useMemo(() => (focusPrograms && focusPrograms.length > 0 ? (paths: FlowPath[]) => groupPaths(paths, focusPrograms) : undefined), [focusPrograms])

  if (state.status === 'hidden') return null

  return (
    <Card className={className} data-testid="event-chart">
      <CardHeader className="pb-3">
        <CardTitle className="text-base">
          {copy.title}
          <HelpTooltip topic="event-chart" />
        </CardTitle>
        {graph && !graph.empty && <CardDescription className="max-w-[62ch]">{copy.description}</CardDescription>}
      </CardHeader>
      <CardContent>
        {state.status === 'loading' && (
          <div className="flex items-center justify-center py-4">
            <LoadingSpinner />
          </div>
        )}
        {state.status === 'error' && <p className="text-sm text-muted-foreground">{translate("The chart couldn't be loaded.")}</p>}
        {graph?.empty && <p className="text-sm text-muted-foreground">{copy.empty}</p>}
        {graph && !graph.empty && (
          <>
            <BlockFlowGraph
              model={graph.model}
              current={graph.current}
              currentPaths={currentPaths}
              boxes={graph.boxes.map((box) => ({
                id: box.id,
                own: box.own,
                head: (
                  <>
                    <span className="block font-semibold [overflow-wrap:anywhere]">{box.group.name}</span>
                    <span className="block text-muted-foreground">{boxRule(box.group.sorter, translate)}</span>
                  </>
                ),
                foot: import.meta.env.FEATURE_PROGRAM_GROUPS ? <RecordLink to={`/program-groups/${box.group.id}/view`} label={fill(translate('Program group #{id}'), { id: box.group.id })} /> : null,
              }))}
              renderNode={(node: FlowViewNode<EventNodeData>) => (
                <EventCard
                  data={node.data}
                  ownLines={ownLines}
                  focusEvent={subject.kind === 'event' ? subject.type : undefined}
                  moneyUnits={moneyUnits}
                  formatMoney={formatMoney}
                  translate={translate}
                  translatePlural={translatePlural}
                />
              )}
              nodeLabel={(node) => fill(translate('Trace the lines through {name}'), { name: cardName(node.data, translate) })}
              renderCaption={(caption) => {
                const node = caption.node(caption.tracedId)
                const name = node && !node.fold ? cardName(node.data, translate) : subjectName(subject, data)

                return caption.isCurrent
                  ? fill(translate('Traced the lines through {name}. Select another card to trace its lines.'), { name })
                  : fill(translate('Traced the lines through {name}. Press Escape or select it again to go back.'), { name })
              }}
              legend={{
                uses: translate('Uses this event'),
                points: translate('Adds to a distributor'),
                quiet: translate("Can't pay"),
                sameBox: translate('Same group'),
                traced: translate('Traced route'),
              }}
              chart={copy.title}
            />
            {data?.capped && <p className="mt-1.5 text-xs text-muted-foreground">{fill(translate('Showing the first {count} programs and distributors for each event.'), { count: PER_EVENT })}</p>}
          </>
        )}
      </CardContent>
    </Card>
  )
}
