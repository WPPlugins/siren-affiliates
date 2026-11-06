import { useState, useCallback, useEffect } from 'react'
import { Copy, Check, Link as LinkIcon } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardHeader, CardTitle, CardDescription, CardContent } from '@service/components/ui/card'
import { Input } from '@service/components/ui/input'
import { Button } from '@service/components/ui/button'
import { useTranslation } from '@service/i18n'
import type { ReferralConfig } from '@core/types/collaborator-dashboard'
import { buildReferralUrl } from '@service/utils/referral-url'
import { writeClipboard } from '@service/lib/clipboard'

interface ReferralUrlGeneratorProps {
  config: ReferralConfig
}

/**
 * Referral URL generator component for collaborators.
 *
 * Allows collaborators to enter any URL and generate a referral link
 * by appending their tracking ID as a query parameter.
 */
export function ReferralUrlGenerator({ config }: ReferralUrlGeneratorProps) {
  const [inputUrl, setInputUrl] = useState(config.baseUrl)
  const [referralUrl, setReferralUrl] = useState(() => buildReferralUrl(config.baseUrl, config) ?? '')
  const [copied, setCopied] = useState(false)
  const { translate } = useTranslation()

  // The site and the code can arrive after the first render (the hosted portal reads
  // them from the API). Show a ready link for the site as soon as both are known, and
  // refresh it when the code changes. Leave a page the collaborator typed alone.
  useEffect(() => {
    setInputUrl((current) => current || config.baseUrl)
    setReferralUrl((current) => {
      const fromInput = buildReferralUrl(inputUrl || config.baseUrl, config)

      return fromInput ?? current
    })
    // inputUrl is read on purpose without being a dependency: typing must not
    // regenerate the link until the collaborator asks for it.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [config.baseUrl, config.trackingId, config.urlReference])

  /**
   * Generate a referral URL from the input URL.
   */
  const generateReferralUrl = useCallback(() => {
    if (!inputUrl) {
      toast.error(translate('Please enter a URL'))
      return
    }

    const built = buildReferralUrl(inputUrl, config)

    if (!built) {
      toast.error(translate('Please enter a valid URL'))
      return
    }

    setReferralUrl(built)
  }, [inputUrl, config, translate])

  /**
   * Copy the referral URL to clipboard.
   */
  const copyToClipboard = useCallback(async () => {
    if (!referralUrl) return

    try {
      await writeClipboard(referralUrl)
      setCopied(true)
      toast.success(translate('Copied to clipboard!'))

      // Reset copied state after 2 seconds
      setTimeout(() => setCopied(false), 2000)
    } catch {
      toast.error(translate('Failed to copy to clipboard'))
    }
  }, [referralUrl, translate])

  /**
   * Handle Enter key press to generate URL.
   */
  const handleKeyDown = useCallback(
    (e: React.KeyboardEvent) => {
      if (e.key === 'Enter') {
        generateReferralUrl()
      }
    },
    [generateReferralUrl]
  )

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <LinkIcon className="h-5 w-5" />
          {translate('Referral URL Generator')}
        </CardTitle>
        <CardDescription>
          {translate('Enter any URL to create a referral link with your tracking code.')}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {/* Your referral code */}
        <div className="flex items-center gap-2 text-sm">
          <span className="text-muted-foreground">{translate('Your referral code:')}</span>
          <code className="rounded bg-muted px-2 py-1 font-mono text-sm">
            {config.trackingId}
          </code>
        </div>

        {/* URL input */}
        <div className="flex gap-2">
          <Input
            type="text"
            placeholder={translate('Enter URL (e.g., https://example.com/product)')}
            value={inputUrl}
            onChange={(e) => setInputUrl(e.target.value)}
            onKeyDown={handleKeyDown}
            className="flex-1"
          />
          <Button onClick={generateReferralUrl}>{translate('Generate')}</Button>
        </div>

        {/* Generated URL */}
        {referralUrl && (
          <div className="space-y-2">
            <label className="text-sm font-medium">{translate('Your Referral Link:')}</label>
            <div className="flex gap-2">
              <Input
                type="text"
                value={referralUrl}
                readOnly
                className="flex-1 font-mono text-sm"
              />
              <Button
                variant="outline"
                size="icon"
                onClick={copyToClipboard}
                title={translate('Copy to clipboard')}
              >
                {copied ? (
                  <Check className="h-4 w-4 text-green-500" />
                ) : (
                  <Copy className="h-4 w-4" />
                )}
              </Button>
            </div>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
