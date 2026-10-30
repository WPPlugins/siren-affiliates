import { useTranslation } from '@service/i18n'
import { HelpTooltip } from '@service/components/help'
import { cn } from '@service/components/lib/utils'
import { useIntegrationPreview } from '@service/hooks/useIntegrationPreview'

/**
 * A one-line notice that the integration preview is on, for the Property
 * screen and each store record screen. The tooltip says what it means.
 * Nothing renders with the preview off.
 */
export function IntegrationPreviewNotice({ className }: { className?: string }) {
  const { translate } = useTranslation()

  if (!useIntegrationPreview()) {
    return null
  }

  return (
    <p
      role="status"
      data-testid="integration-preview-notice"
      className={cn('flex items-center rounded-md border border-dashed px-3 py-2 text-sm text-muted-foreground', className)}
    >
      <span>{translate('Integration preview is on. These integrations aren’t connected, and nothing is sent to a store.')}</span>
      <HelpTooltip topic="integration-preview" side="bottom" />
    </p>
  )
}

/**
 * The badge that marks an integration shown only for the preview, with a
 * tooltip that says it isn't connected.
 */
export function PreviewBadge({ name }: { name?: string }) {
  const { translate } = useTranslation()

  return (
    <HelpTooltip topic="integration-preview-badge">
      <span
        tabIndex={0}
        className="status-badge status-gray cursor-help"
        data-testid={name ? `preview-badge-${name}` : 'preview-badge'}
      >
        {translate('Preview')}
      </span>
    </HelpTooltip>
  )
}
