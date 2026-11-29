import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetDescription,
} from '@service/components/ui/sheet'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { getDrawerContent, type HelpTopic } from './help-content'
import { usePlatform } from '@service/contexts/platform'
import { useDocsContent, docsSlugFor } from './use-docs-content'
import { MarkdownRenderer } from './markdown-renderer'
import { useTranslation } from '@service/i18n'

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

  const { translate } = useTranslation()
  // Use WordPress content if available, otherwise fall back to static
  const hasDocsContent = !!docsMarkdown?.trim() && !error
  // A topic with no documentation page, or whose page failed to load, shows its own sections when it has them.
  const fallback = !hasDocsContent && topic ? getDrawerContent(topic) : undefined
  const title = hasDocsContent ? docsTitle : fallback ? translate(fallback.title) : 'Documentation'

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
            ) : fallback ? (
              <div className="space-y-4" data-testid="help-drawer-sections">
                {fallback.sections.map((section, index) => (
                  <section key={section.heading ?? index} className="space-y-1">
                    {section.heading && <h3 className="text-sm font-medium">{translate(section.heading)}</h3>}
                    <MarkdownRenderer content={translate(section.content)} className="text-muted-foreground" />
                  </section>
                ))}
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
