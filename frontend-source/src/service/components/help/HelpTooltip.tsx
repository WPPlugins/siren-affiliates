import * as React from 'react'
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from '@service/components/ui/tooltip'
import { HelpIcon } from './HelpIcon'
import { usePlatform } from '@service/contexts/platform'
import { getTooltipContent, type HelpTooltipContent, type HelpTopic } from './help-content'
import { isDocsHiddenOnPlatform } from './use-docs-content'
import { useTranslation } from '@service/i18n'
import { EditorFlowChart } from './EditorFlowChart'
import { tooltipFlow } from './tooltip-flows'
import { EDGE_GAP, sideWithRoom, type Side } from './tooltip-side'

interface HelpTooltipProps {
  /** Key to look up content in help-content.ts */
  topic?: HelpTopic
  /**
   * Words a screen builds itself, already translated, shown in place of a
   * topic's, such as a trigger's help that a later moment brings
   * from the server. It carries no "Learn more" and no example chart.
   */
  content?: Pick<HelpTooltipContent, 'title' | 'summary'>
  /** Optional custom trigger element (defaults to HelpIcon) */
  children?: React.ReactNode
  /** Side of the trigger to show tooltip */
  side?: 'top' | 'right' | 'bottom' | 'left'
  /** Callback when "Learn more" is clicked */
  onLearnMore?: (topic: HelpTopic) => void
}

/**
 * Contextual help tooltip that displays brief explanations.
 *
 * Usage:
 * ```tsx
 * <Label>
 *   Attribution Model
 *   <HelpTooltip topic="attribution-model" />
 * </Label>
 * ```
 */
export function HelpTooltip({
  topic,
  content: given,
  children,
  side = 'top',
  onLearnMore,
}: HelpTooltipProps) {
  const { isWordPress } = usePlatform()
  const i18n = useTranslation()
  const { translate } = i18n
  const [open, setOpen] = React.useState(false)
  const [openSide, setOpenSide] = React.useState<Side>(side)
  const trigger = React.useRef<HTMLElement>(null)
  // The side is measured each time it opens, so it fits the screen as it is then.
  const openOrClose = React.useCallback(
    (next: boolean) => {
      if (next) setOpenSide(sideWithRoom(side, trigger.current, window.innerWidth))
      setOpen(next)
    },
    [side],
  )
  const content = given === undefined ? (topic === undefined ? undefined : getTooltipContent(topic)) : null
  // A small example chart, for the topics in TOOLTIP_FLOW_TOPICS where a picture explains more than the words.
  const flow = React.useMemo(() => (open && topic !== undefined && given === undefined ? tooltipFlow(topic, i18n) : null), [open, topic, given, i18n])

  // Given words are shown as they come, since the screen translated them, and
  // given words with no summary show no "?" at all. A topic's are translated here.
  const words = given !== undefined ? (given.summary.trim() === '' ? null : given) : content ? { title: translate(content.title), summary: translate(isWordPress && content.wordpressSummary !== undefined ? content.wordpressSummary : content.summary) } : null
  if (!words) {
    return null
  }

  // Radix opens a tooltip on hover and focus, which a phone never sends, and
  // closes it on a tap. A tap toggles it here instead, so help reads on touch
  // screens too. A mouse keeps Radix's own handling.
  const handleTouchPointerDown = (e: React.PointerEvent) => {
    if (e.pointerType === 'touch') e.preventDefault()
  }

  const handleClick = (e: React.MouseEvent) => {
    e.preventDefault()
    openOrClose(!open)
  }

  const handleLearnMoreClick = (e: React.MouseEvent) => {
    e.preventDefault()
    if (content?.learnMoreTopic && onLearnMore) {
      onLearnMore(content.learnMoreTopic)
    }
  }

  return (
    <TooltipProvider delayDuration={300}>
      <Tooltip open={open} onOpenChange={openOrClose}>
        <TooltipTrigger ref={trigger as React.Ref<HTMLButtonElement>} asChild onPointerDown={handleTouchPointerDown} onClick={handleClick}>
          {children || <HelpIcon className="ml-1.5 inline-block align-middle" />}
        </TooltipTrigger>
        {/* It keeps EDGE_GAP from each edge of the screen and is never wider than the screen less that gap on both sides. */}
        <TooltipContent
          side={openSide}
          collisionPadding={EDGE_GAP}
          avoidCollisions
          className={`${flow || content?.legend ? 'w-80' : ''} max-w-[min(20rem,calc(100vw-1rem))] bg-popover text-popover-foreground border shadow-md p-3`}
        >
          <div className="space-y-2">
            <p className="font-medium text-sm">{words.title}</p>
            <p className="text-xs text-muted-foreground leading-relaxed">
              {words.summary}
            </p>
            {content?.legend && (
              // Each status on a line of its own, beside the badge the screen shows.
              <dl className="grid grid-cols-[auto_1fr] items-baseline gap-x-3 gap-y-2 border-t pt-2" data-testid="help-legend">
                {content.legend.map((row) => (
                  <React.Fragment key={row.label}>
                    <dt>
                      <span className={`status-badge ${row.badge}`}>{translate(row.label)}</span>
                    </dt>
                    <dd className="text-xs leading-snug text-muted-foreground">{translate(row.text)}</dd>
                  </React.Fragment>
                ))}
              </dl>
            )}
            {flow && <EditorFlowChart title={translate('For example')} flow={flow} className="mt-2 p-2" />}
            {content?.image && (
              <img
                src={content.image}
                alt=""
                className="w-full h-auto rounded mt-2"
              />
            )}
            {content?.learnMoreTopic && onLearnMore && !isDocsHiddenOnPlatform(content.learnMoreTopic, isWordPress) && (
              <button
                onClick={handleLearnMoreClick}
                className="text-xs text-primary hover:underline font-medium"
              >
                {translate('Learn more')}
              </button>
            )}
          </div>
        </TooltipContent>
      </Tooltip>
    </TooltipProvider>
  )
}
