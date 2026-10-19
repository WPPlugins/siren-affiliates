import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetDescription,
} from '@service/components/ui/sheet'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { type HelpTopic } from './help-content'
import { usePlatform } from '@service/contexts/platform'
import { useDocsContent, docsSlugFor } from './use-docs-content'
import { MarkdownRenderer } from './markdown-renderer'

interface HelpDrawerProps {
  /** Topic to display content for */
  topic: HelpTopic | null
  /** Whether the drawer is open */
  open: boolean
  /** Callback when open state changes */
  onOpenChange: (open: boolean) => void
}

/**
 * Slide-out drawer for detailed help content.
 *
 * Attempts to fetch content from backend documentation first,
 * falling back to static content if unavailable.
 */
export function HelpDrawer({ topic, open, onOpenChange }: HelpDrawerProps) {
  const { isWordPress } = usePlatform()
  const hasDocsMapping = topic ? docsSlugFor(topic, isWordPress) !== null : false

  // Only fetch if drawer is open and we have a docs mapping
  const {
    title: docsTitle,
    markdown: docsMarkdown,
    excerpt: docsExcerpt,
    updatedAt: docsUpdatedAt,
    videoEmbedHtml,
    isLoading,
    error,
  } = useDocsContent(topic, open && hasDocsMapping)

  // Use WordPress content if available, otherwise fall back to static
  const hasDocsContent = !!docsMarkdown?.trim() && !error
  const title = hasDocsContent ? docsTitle : 'Documentation'

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent className="overflow-y-auto">
        {isLoading ? (
          <div className="flex items-center justify-center py-12">
            <LoadingSpinner />
          </div>
        ) : (
          <>
            <SheetHeader className="mb-6">
              {title && <SheetTitle>{title}</SheetTitle>}
              <SheetDescription className="sr-only">
                Help documentation for {title}
              </SheetDescription>
            </SheetHeader>

            {hasDocsContent ? (
              // Render backend-provided markdown content
              <div className="space-y-4">
                {videoEmbedHtml && (
                  <div
                    className="aspect-video rounded-md border overflow-hidden"
                    // TODO: backend must sanitize and only return safe embed HTML
                    dangerouslySetInnerHTML={{ __html: videoEmbedHtml }}
                  />
                )}
                <MarkdownRenderer
                  content={docsMarkdown}
                  className="text-muted-foreground"
                />
                {docsExcerpt && (
                  <p className="text-xs text-muted-foreground">{docsExcerpt}</p>
                )}
                {docsUpdatedAt && (
                  <p className="text-xs text-muted-foreground">
                    Updated {docsUpdatedAt}
                  </p>
                )}
              </div>
            ) : (
              <div className="space-y-2">
                <p className="text-sm text-muted-foreground">
                  Documentation is unavailable right now.
                </p>
                <p className="text-xs text-muted-foreground">
                  Try again later or view the docs on sirenaffiliates.com.
                </p>
              </div>
            )}
          </>
        )}
      </SheetContent>
    </Sheet>
  )
}
