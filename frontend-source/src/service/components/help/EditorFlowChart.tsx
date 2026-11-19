import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import { ArrowDown } from 'lucide-react'
import { StaticFlowGraph, type StaticFlowNode } from '@service/components/flow-graph'
import { cn } from '@service/components/lib/utils'
import { Button } from '@service/components/ui/button'
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@service/components/ui/tooltip'
import { useTranslation } from '@service/i18n'
import { FlowChart } from './FlowChart'
import type { EditorFlow, EditorFlowCard } from './editor-flow'

/** The chart's footer line on what's missing, and the prompt on a card that needs an answer. */
const WARNING_TEXT = 'text-amber-700 dark:text-amber-400'

/** A line naming a card's rest, with the full list a hover or a tab away. */
function MoreValue({ card }: { card: EditorFlowCard }) {
  return (
    <TooltipProvider delayDuration={200}>
      <Tooltip>
        <TooltipTrigger asChild>
          <span tabIndex={0} className="pointer-events-auto cursor-help rounded-sm font-normal text-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300">
            {card.value}
          </span>
        </TooltipTrigger>
        <TooltipContent side="bottom" className="max-w-xs border bg-popover p-2 text-popover-foreground">
          <ul className="space-y-1 text-xs">
            {card.more?.map((name, index) => <li key={index}>{name}</li>)}
          </ul>
        </TooltipContent>
      </Tooltip>
    </TooltipProvider>
  )
}

function CardContent({ node, showNeeds }: { node: StaticFlowNode<EditorFlowCard>; showNeeds: boolean }) {
  const card = node.data
  const quiet = node.dashed || (card.unanswered && !(showNeeds && !card.optional))

  if (node.plain) {
    return (
      <>
        {card.eyebrow}
        {card.value && <span className="block font-medium text-foreground">{card.value}</span>}
      </>
    )
  }

  return (
    <div className="text-center [text-wrap:balance]" data-unanswered={card.unanswered ? 'true' : undefined}>
      {card.eyebrow && <div className="mb-0.5 text-xs text-muted-foreground">{card.eyebrow}</div>}
      {card.value && (
        <div className={cn('font-medium', node.spans ? 'text-sm' : 'text-xs', quiet && 'text-muted-foreground', card.unanswered && !card.optional && showNeeds && WARNING_TEXT)}>
          {card.more ? <MoreValue card={card} /> : card.value}
        </div>
      )}
      {card.note && <div className="mt-0.5 text-xs text-muted-foreground">{card.note}</div>}
    </div>
  )
}

export interface EditorFlowChartProps {
  title: string
  flow: EditorFlow
  footer?: React.ReactNode
  /** Scrolls the form to a card's section. Without it the cards are only read. */
  onStepClick?: (sectionId: string) => void
  /**
   * Draws a card that still needs an answer in amber, with its prompt. An editor
   * turns it on. A wizard leaves it off for steps the person has not reached, where
   * a bare card is no fault yet.
   */
  showNeeds?: boolean
  /**
   * Lets every card with a section be selected, though the page does not draw
   * that section. A wizard's Review draws none of its steps' cards, and selecting a card opens its step.
   */
  anySectionSelectable?: boolean
  /** The section of the form in view. Its cards wear a ring. */
  activeSection?: string | null
  /** Lets the chart run left to right when its column has the room. */
  sideways?: boolean
  className?: string
}

/**
 * The chart an editor draws beside its form, of how the settings in the form work
 * together right now. Clicking a card scrolls the form to the section that sets it.
 */
export function EditorFlowChart({ title, flow, footer, onStepClick, activeSection, showNeeds = false, anySectionSelectable = false, sideways = false, className }: EditorFlowChartProps) {
  const { translate } = useTranslation()
  const chart = useRef<HTMLDivElement>(null)
  // After a card sends a phone up to the form, how it gets back to the chart below.
  const [away, setAway] = useState(false)
  // A section the form doesn't draw on this plan has nowhere to scroll to, so its cards are only read.
  const [missing, setMissing] = useState('')

  // Runs after every render, since the form can draw a section with no prop changing here.
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useLayoutEffect(() => {
    if (!onStepClick || anySectionSelectable) return

    const ids = [...new Set(flow.nodes.flatMap((node) => (node.data.section ? [node.data.section.id] : [])))]
    setMissing(ids.filter((id) => !document.getElementById(id)).join(' '))
  })

  // A tall chart scrolls inside its sidebar, so keep the section in view on show. The page itself never moves for this.
  useEffect(() => {
    const box = chart.current?.closest('aside')
    const card = chart.current?.querySelector<HTMLElement>('[data-focused]')
    if (!box || !card || box.scrollHeight <= box.clientHeight) return

    const top = card.getBoundingClientRect().top - box.getBoundingClientRect().top
    if (top < 0 || top + card.offsetHeight > box.clientHeight) box.scrollTop += top - 16
  }, [activeSection])

  const nodes = useMemo(
    () =>
      flow.nodes.map((node) => ({
        ...node,
        needs: showNeeds && Boolean(node.data.unanswered) && !node.data.optional,
        selectable: Boolean(onStepClick && node.data.section && !missing.split(' ').includes(node.data.section.id)),
        focused: Boolean(activeSection && node.data.section?.id === activeSection),
      })),
    [flow, onStepClick, activeSection, missing, showNeeds],
  )

  return (
    <FlowChart title={title} className={cn('p-3', className)} footer={footer}>
      <div ref={chart} className="w-full scroll-mt-20">
        <StaticFlowGraph
          nodes={nodes}
          edges={flow.edges}
          label={title}
          renderNode={(node) => <CardContent node={node} showNeeds={showNeeds} />}
          onSelect={(node) => {
            if (!node.data.section) return
            onStepClick?.(node.data.section.id)
            setAway(true)
          }}
          nodeLabel={(node) => translate('Go to %s').replace('%s', node.data.section?.name ?? '')}
          sideways={sideways}
        />
      </div>
      {away && (
        <Button
          type="button"
          size="sm"
          variant="secondary"
          className="fixed bottom-4 right-4 z-40 shadow-md lg:hidden"
          onClick={() => {
            chart.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
            setAway(false)
          }}
        >
          <ArrowDown className="mr-1 h-4 w-4" aria-hidden="true" />
          {translate('Back to chart')}
        </Button>
      )}
    </FlowChart>
  )
}

/** The one line under a chart that says what it still needs. A chart with all it needs has none. */
export function EditorFlowSummary({ children }: { children: React.ReactNode }) {
  return <div className={cn('mt-3 border-t pt-3 text-center text-xs font-medium', WARNING_TEXT)}>{children}</div>
}
