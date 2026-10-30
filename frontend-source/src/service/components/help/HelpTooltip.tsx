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
  const { translate } = useTranslation()
  const content = getTooltipContent(topic)
  const [open, setOpen] = React.useState(false)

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
          className="max-w-xs bg-popover text-popover-foreground border shadow-md p-3"
        >
          <div className="space-y-2">
            <p className="font-medium text-sm">{translate(content.title)}</p>
            <p className="text-xs text-muted-foreground leading-relaxed">
              {translate(content.summary)}
            </p>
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
