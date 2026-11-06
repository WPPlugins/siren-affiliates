import { useEffect, useState } from 'react'
import { Copy, Check, Tag, Percent, Gift } from 'lucide-react'
import { toast } from 'sonner'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'
import { Card, CardContent } from '@service/components/ui/card'
import { Button } from '@service/components/ui/button'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { HelpTooltip } from '@service/components/help/HelpTooltip'
import { HelpDrawer } from '@service/components/help/HelpDrawer'
import type { HelpTopic } from '@service/components/help/help-content'
import { useTranslation } from '@service/i18n'
import type { CollaboratorCoupon } from '@core/types/collaborator-dashboard'
import { writeClipboard } from '@service/lib/clipboard'

// =============================================================================
// MAIN COMPONENT
// =============================================================================

interface CollaboratorCouponsScreenProps {
  /**
   * Whether the organization can credit a collaborator for a coupon at all. A platform
   * passes false when no active integration reports coupons, and the page then says so
   * instead of telling the collaborator to ask for a code nobody can issue.
   */
  couponSourceAvailable?: boolean
  /**
   * Whether to offer a code to share. A platform passes this to leave out
   * codes a shopper cannot type, such as the Stripe promotion code IDs Siren
   * Cloud binds so it can recognise Stripe's discounts. Every code is offered
   * without it.
   */
  isShareable?: (code: string) => boolean
}

/**
 * Coupons screen showing the collaborator's coupon codes.
 */
export function CollaboratorCouponsScreen({ couponSourceAvailable = true, isShareable }: CollaboratorCouponsScreenProps = {}) {
  const {
    collaboratorId,
    coupons: allCoupons,
    isLoadingCoupons,
    error,
    fetchCoupons,
  } = useCollaboratorDashboardStore()
  const { translate } = useTranslation()
  // A code bound in more than one store is shown once.
  const coupons = (isShareable ? allCoupons.filter((coupon) => isShareable(coupon.code)) : allCoupons).filter(
    (coupon, index, all) => all.findIndex((other) => other.code === coupon.code) === index
  )

  const [drawerTopic, setDrawerTopic] = useState<HelpTopic | null>(null)
  const handleLearnMore = (topic: HelpTopic) => setDrawerTopic(topic)

  useEffect(() => {
    if (collaboratorId) {
      fetchCoupons()
    }
  }, [collaboratorId, fetchCoupons])

  if (!collaboratorId) {
    return (
      <div className="flex items-center justify-center py-8">
        <p className="text-muted-foreground">{translate('Unable to load coupons. Please try again.')}</p>
      </div>
    )
  }

  return (
    <div>
      <div className="mb-4">
        <h1 className="text-2xl font-semibold">
          {translate('Coupons')}
          <HelpTooltip topic="collab-coupons" onLearnMore={handleLearnMore} />
        </h1>
        <p className="text-muted-foreground">
          {translate('Your coupon codes for sharing with customers.')}
        </p>
      </div>

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      {isLoadingCoupons ? (
        <div className="flex items-center justify-center py-8">
          <LoadingSpinner />
        </div>
      ) : coupons.length === 0 ? (
        <Card>
          <CardContent className="py-8 text-center">
            {couponSourceAvailable ? (
              <>
                <p className="text-muted-foreground">
                  {translate('You don\'t have any coupon codes yet.')}
                </p>
                <p className="text-sm text-muted-foreground mt-2">
                  {translate('Contact your program manager to get coupon codes assigned.')}
                </p>
              </>
            ) : (
              <>
                <p className="text-muted-foreground">
                  {translate('This organization does not use coupon codes.')}
                </p>
                <p className="text-sm text-muted-foreground mt-2">
                  {translate('Share your referral link from the dashboard to earn credit for the people you send.')}
                </p>
              </>
            )}
          </CardContent>
        </Card>
      ) : (
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
          {coupons.map((coupon) => (
            <CouponCard key={coupon.code} coupon={coupon} />
          ))}
        </div>
      )}

      {/* Help Drawer */}
      <HelpDrawer
        topic={drawerTopic}
        open={!!drawerTopic}
        onOpenChange={(open) => !open && setDrawerTopic(null)}
      />
    </div>
  )
}

interface CouponCardProps {
  coupon: CollaboratorCoupon
}

function CouponCard({ coupon }: CouponCardProps) {
  const [copied, setCopied] = useState(false)
  const { translate } = useTranslation()

  const copyToClipboard = async () => {
    try {
      await writeClipboard(coupon.code)
      setCopied(true)
      toast.success(translate('Coupon code copied!'))
      setTimeout(() => setCopied(false), 2000)
    } catch {
      toast.error(translate('Failed to copy to clipboard'))
    }
  }

  // Determine icon based on coupon code pattern
  const getCouponIcon = () => {
    const code = coupon.code.toUpperCase()
    if (code.includes('SHIP') || code.includes('FREE')) {
      return <Gift className="h-5 w-5 text-purple-500" />
    }
    if (code.includes('%') || /\d+/.test(code)) {
      return <Percent className="h-5 w-5 text-green-500" />
    }
    return <Tag className="h-5 w-5 text-blue-500" />
  }

  return (
    <Card className="overflow-hidden">
      <div className="bg-gradient-to-r from-primary/10 to-primary/5 px-4 py-3 border-b">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            {getCouponIcon()}
            <span className="font-mono font-bold text-lg tracking-wide">{coupon.code}</span>
          </div>
          <Button
            variant="ghost"
            size="icon"
            onClick={copyToClipboard}
            aria-label={copied ? translate('Copied') : translate('Copy coupon code')}
            className="h-8 w-8"
          >
            {copied ? (
              <Check className="h-4 w-4 text-green-500" />
            ) : (
              <Copy className="h-4 w-4" />
            )}
          </Button>
        </div>
      </div>
      <CardContent className="pt-4">
        {coupon.description && (
          <p className="text-sm text-muted-foreground mb-3">{coupon.description}</p>
        )}
        <div className="flex items-center justify-between">
          <Button
            variant="outline"
            size="sm"
            onClick={copyToClipboard}
            className="text-xs"
          >
            {copied ? translate('Copied!') : translate('Copy Code')}
          </Button>
          {coupon.dateCreated && (
            <span className="text-xs text-muted-foreground">
              {translate('Added')} {new Date(coupon.dateCreated).toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric',
                year: 'numeric',
              })}
            </span>
          )}
        </div>
      </CardContent>
    </Card>
  )
}
