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
  const content = getTooltipContent(topic)

  if (!content) {
    return null
  }

  const handleLearnMoreClick = (e: React.MouseEvent) => {
    e.preventDefault()
    if (content.learnMoreTopic && onLearnMore) {
      onLearnMore(content.learnMoreTopic)
    }
  }

  return (
    <TooltipProvider delayDuration={300}>
      <Tooltip>
        <TooltipTrigger asChild>
          {children || <HelpIcon className="ml-1.5 inline-block align-middle" />}
        </TooltipTrigger>
        <TooltipContent
          side={side}
          className="max-w-xs bg-popover text-popover-foreground border shadow-md p-3"
        >
          <div className="space-y-2">
            <p className="font-medium text-sm">{content.title}</p>
            <p className="text-xs text-muted-foreground leading-relaxed">
              {content.summary}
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
                Learn more
              </button>
            )}
          </div>
        </TooltipContent>
      </Tooltip>
    </TooltipProvider>
  )
}
