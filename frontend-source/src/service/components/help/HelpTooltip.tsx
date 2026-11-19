import * as React from 'react'
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from '@service/components/ui/tooltip'
import { HelpIcon } from './HelpIcon'
import { usePlatform } from '@service/contexts/platform'
import { getTooltipContent, type HelpTopic } from './help-content'
import { isDocsHiddenOnPlatform } from './use-docs-content'
import { useTranslation } from '@service/i18n'
import { EditorFlowChart } from './EditorFlowChart'
import { tooltipFlow } from './tooltip-flows'

interface HelpTooltipProps {
  /** Key to look up content in help-content.ts */
  topic: HelpTopic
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
  children,
  side = 'top',
  onLearnMore,
}: HelpTooltipProps) {
  const { isWordPress } = usePlatform()
  const i18n = useTranslation()
  const { translate } = i18n
  const [open, setOpen] = React.useState(false)
  const content = getTooltipContent(topic)
  // A small example chart, for the topics in TOOLTIP_FLOW_TOPICS where a picture explains more than the words.
  const flow = React.useMemo(() => (open ? tooltipFlow(topic, i18n) : null), [open, topic, i18n])

  if (!content) {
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
    setOpen((wasOpen) => !wasOpen)
  }

  const handleLearnMoreClick = (e: React.MouseEvent) => {
    e.preventDefault()
    if (content.learnMoreTopic && onLearnMore) {
      onLearnMore(content.learnMoreTopic)
    }
  }

  return (
    <TooltipProvider delayDuration={300}>
      <Tooltip open={open} onOpenChange={setOpen}>
        <TooltipTrigger asChild onPointerDown={handleTouchPointerDown} onClick={handleClick}>
          {children || <HelpIcon className="ml-1.5 inline-block align-middle" />}
        </TooltipTrigger>
        <TooltipContent
          side={side}
          className={`${flow ? 'w-80 max-w-[calc(100vw-2rem)]' : 'max-w-xs'} bg-popover text-popover-foreground border shadow-md p-3`}
        >
          <div className="space-y-2">
            <p className="font-medium text-sm">{translate(content.title)}</p>
            <p className="text-xs text-muted-foreground leading-relaxed">
              {translate(content.summary)}
            </p>
            {flow && <EditorFlowChart title={translate('For example')} flow={flow} className="mt-2 p-2" />}
            {content.image && (
              <img
                src={content.image}
                alt=""
                className="w-full h-auto rounded mt-2"
              />
            )}
            {content.learnMoreTopic && onLearnMore && !isDocsHiddenOnPlatform(content.learnMoreTopic, isWordPress) && (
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
