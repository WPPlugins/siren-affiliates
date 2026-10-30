import { useEffect, useState } from 'react'
import { AlertTriangle } from 'lucide-react'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'
import { Card, CardHeader, CardTitle, CardDescription, CardContent, CardFooter } from '@service/components/ui/card'
import { Button } from '@service/components/ui/button'
import { Input } from '@service/components/ui/input'
import { Label } from '@service/components/ui/label'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { Checkbox } from '@service/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@service/components/ui/dialog'
import { HelpTooltip } from '@service/components/help/HelpTooltip'
import { HelpDrawer } from '@service/components/help/HelpDrawer'
import { StripeConnectCard } from './StripeConnectCard'
import { PayPalReceiverCard } from '@service/components/payouts/PayPalReceiverCard'
import type { HelpTopic } from '@service/components/help/help-content'
import type { CollaboratorProfileInput } from '@core/types/collaborator-dashboard'
import { useTranslation } from '@service/i18n'

/** Which payout cards the organization's plan includes. */
export interface PayoutMethodsIncluded {
  stripe: boolean
  paypal: boolean
}

interface CollaboratorProfileScreenProps {
  /**
   * Which payout cards the organization's plan includes. Siren Cloud passes
   * it, so the screen doesn't ask for an account the plan has none of. Left
   * out, each card asks its own endpoint and hides on a 403 or 404, as on
   * WordPress.
   */
  payoutMethods?: PayoutMethodsIncluded | null
}

/** The id of the payout setup cards, which payout emails and the dashboard link to. */
export const PAYOUT_SETUP_ANCHOR = 'payouts'

/**
 * Profile screen allowing collaborators to view and edit their profile.
 */
export function CollaboratorProfileScreen({ payoutMethods }: CollaboratorProfileScreenProps = {}) {
  const { translate } = useTranslation()
  const {
    collaboratorId,
    profile,
    isLoadingProfile,
    isUpdatingProfile,
    error,
    fetchProfile,
    updateProfile,
  } = useCollaboratorDashboardStore()

  const [isEditing, setIsEditing] = useState(false)

  // A payout email and the dashboard's waiting banner link here with
  // #payouts. The cards render once the profile has loaded, so scroll to
  // them then. The hash is read from the window because WordPress renders
  // this screen outside a router too.
  const profileLoaded = Boolean(profile)
  useEffect(() => {
    if (!profileLoaded || typeof window === 'undefined' || window.location.hash !== '#payouts') return
    document.getElementById(PAYOUT_SETUP_ANCHOR)?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
  }, [profileLoaded])
  const [formData, setFormData] = useState<CollaboratorProfileInput>({
    fullName: '',
    nickname: '',
    referralCode: '',
  })

  // Referral code change confirmation
  const [showReferralWarning, setShowReferralWarning] = useState(false)
  const [acknowledgedRisk, setAcknowledgedRisk] = useState(false)

  // Help drawer
  const [drawerTopic, setDrawerTopic] = useState<HelpTopic | null>(null)
  const handleLearnMore = (topic: HelpTopic) => setDrawerTopic(topic)

  useEffect(() => {
    if (collaboratorId) {
      fetchProfile()
    }
  }, [collaboratorId, fetchProfile])

  useEffect(() => {
    if (profile) {
      setFormData({
        fullName: profile.fullName || '',
        nickname: profile.nickname || '',
        referralCode: profile.referralCode || '',
      })
    }
  }, [profile])

  const handleInputChange = (field: keyof CollaboratorProfileInput, value: string) => {
    setFormData((prev) => ({ ...prev, [field]: value }))
  }

  const referralCodeChanged = profile?.referralCode !== formData.referralCode && formData.referralCode !== ''

  const handleSaveClick = () => {
    if (referralCodeChanged) {
      setShowReferralWarning(true)
      setAcknowledgedRisk(false)
    } else {
      performSave()
    }
  }

  const performSave = async () => {
    try {
      await updateProfile(formData)
      setIsEditing(false)
      setShowReferralWarning(false)
      setAcknowledgedRisk(false)
    } catch {
      // Error is handled by the store
    }
  }

  const handleConfirmReferralChange = () => {
    if (acknowledgedRisk) {
      performSave()
    }
  }

  const handleCancel = () => {
    setIsEditing(false)
    setShowReferralWarning(false)
    setAcknowledgedRisk(false)
    if (profile) {
      setFormData({
        fullName: profile.fullName || '',
        nickname: profile.nickname || '',
        referralCode: profile.referralCode || '',
      })
    }
  }

  if (!collaboratorId) {
    return (
      <div className="flex items-center justify-center py-8">
        <p className="text-muted-foreground">Unable to load profile. Please try again.</p>
      </div>
    )
  }

  if (isLoadingProfile && !profile) {
    return (
      <div className="flex items-center justify-center py-8">
        <LoadingSpinner />
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold">
          Profile
          <HelpTooltip topic="collab-profile" onLearnMore={handleLearnMore} />
        </h1>
        <p className="text-muted-foreground">
          View and manage your account information.
        </p>
      </div>

      {error && (
        <div className="p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Account Information</CardTitle>
          <CardDescription>
            Your basic account details. Some fields may be read-only.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          {/* Email - Read Only */}
          <div className="space-y-2">
            <Label htmlFor="email">Email</Label>
            <Input
              id="email"
              type="email"
              value={profile?.email || ''}
              disabled
              className="bg-muted"
            />
            <p className="text-xs text-muted-foreground">
              Contact your administrator to change your email.
            </p>
          </div>

          {/* Full Name */}
          <div className="space-y-2">
            <Label htmlFor="fullName">Full Name</Label>
            <Input
              id="fullName"
              type="text"
              value={formData.fullName}
              onChange={(e) => handleInputChange('fullName', e.target.value)}
              disabled={!isEditing}
              className={!isEditing ? 'bg-muted' : ''}
            />
          </div>

          {/* Nickname */}
          <div className="space-y-2">
            <Label htmlFor="nickname">Nickname (Display Name)</Label>
            <Input
              id="nickname"
              type="text"
              value={formData.nickname}
              onChange={(e) => handleInputChange('nickname', e.target.value)}
              disabled={!isEditing}
              className={!isEditing ? 'bg-muted' : ''}
              placeholder={translate('Optional')}
            />
          </div>

          {/* Referral Code - Editable with warning */}
          <div className="space-y-2">
            <Label htmlFor="referralCode">
              Referral Code
              <HelpTooltip topic="collab-referral-code" onLearnMore={handleLearnMore} />
            </Label>
            <Input
              id="referralCode"
              type="text"
              value={formData.referralCode}
              onChange={(e) => handleInputChange('referralCode', e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, ''))}
              disabled={!isEditing}
              className={`font-mono ${!isEditing ? 'bg-muted' : ''}`}
              placeholder={translate('Your unique referral code')}
            />
            {isEditing && (
              <p className="text-xs text-muted-foreground">
                Letters and numbers only. This code is used in your referral URLs.
              </p>
            )}
            {isEditing && referralCodeChanged && (
              <p className="text-xs text-amber-700 dark:text-amber-400 flex items-center gap-1">
                <AlertTriangle className="h-3 w-3" />
                Changing your referral code will require updating all your URLs.
              </p>
            )}
          </div>

          {/* Status - Read Only */}
          <div className="space-y-2">
            <Label htmlFor="status">Account Status</Label>
            <div className="flex items-center gap-2">
              <span
                className={
                  profile?.status === 'active'
                    ? 'status-badge status-green'
                    : profile?.status === 'pending'
                      ? 'status-badge status-yellow'
                      : 'status-badge status-gray'
                }
              >
                {profile?.status ? profile.status.charAt(0).toUpperCase() + profile.status.slice(1) : 'Unknown'}
              </span>
            </div>
          </div>

          {/* Member Since - Read Only */}
          {profile?.dateCreated && (
            <div className="space-y-2">
              <Label>Member Since</Label>
              <p className="text-sm text-muted-foreground">
                {new Date(profile.dateCreated).toLocaleDateString('en-US', {
                  year: 'numeric',
                  month: 'long',
                  day: 'numeric',
                })}
              </p>
            </div>
          )}
        </CardContent>
        <CardFooter className="flex justify-end gap-2">
          {isEditing ? (
            <>
              <Button variant="outline" onClick={handleCancel} disabled={isUpdatingProfile}>
                {translate('Cancel')}
              </Button>
              <Button onClick={handleSaveClick} disabled={isUpdatingProfile}>
                {isUpdatingProfile ? 'Saving...' : 'Save Changes'}
              </Button>
            </>
          ) : (
            <Button onClick={() => setIsEditing(true)}>Edit Profile</Button>
          )}
        </CardFooter>
      </Card>

      {/* Payout setup. Payout emails and the dashboard link here. */}
      <div id={PAYOUT_SETUP_ANCHOR} className="space-y-6 scroll-mt-4">
        {/* Stripe payout connection */}
        {import.meta.env.FEATURE_STRIPE_CONNECT && payoutMethods?.stripe !== false && (
          <StripeConnectCard collaboratorId={collaboratorId} email={profile?.email || ''} />
        )}

        {/* PayPal payout address. PayPal payouts ship with Plus and up. */}
        {import.meta.env.FEATURE_PAYPAL_PAYOUTS && payoutMethods?.paypal !== false && <PayPalReceiverCard collaboratorId={collaboratorId} audience="self" />}
      </div>

      {/* Referral Code Change Warning Dialog */}
      <Dialog open={showReferralWarning} onOpenChange={setShowReferralWarning}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2 text-amber-700 dark:text-amber-400">
              <AlertTriangle className="h-5 w-5" />
              Changing Referral Code
            </DialogTitle>
            <DialogDescription className="pt-2">
                You are about to change your referral code from{' '}
                <code className="bg-muted px-1.5 py-0.5 rounded font-mono text-sm">
                  {profile?.referralCode}
                </code>{' '}
                to{' '}
                <code className="bg-muted px-1.5 py-0.5 rounded font-mono text-sm">
                  {formData.referralCode}
                </code>
            </DialogDescription>
          </DialogHeader>
              <div className="bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 rounded-lg p-3 text-sm text-amber-800 dark:text-amber-200">
                <p className="font-medium mb-2">Important:</p>
                <ul className="list-disc list-inside space-y-1 text-amber-700 dark:text-amber-300">
                  <li>Your old referral code will continue to work temporarily</li>
                  <li>If someone else claims your old code, it will stop working for you</li>
                  <li>All existing URLs using the old code should be updated</li>
                  <li>This change cannot be automatically undone</li>
                </ul>
              </div>
          <div className="flex items-start gap-3 py-2">
            <Checkbox
              id="acknowledge-risk"
              checked={acknowledgedRisk}
              onCheckedChange={(checked) => setAcknowledgedRisk(checked === true)}
            />
            <Label
              htmlFor="acknowledge-risk"
              className="text-sm font-normal leading-relaxed cursor-pointer"
            >
              I understand the risk and will update my URLs promptly
            </Label>
          </div>
          <DialogFooter>
            <Button
              variant="outline"
              onClick={() => setShowReferralWarning(false)}
              disabled={isUpdatingProfile}
            >
              {translate('Cancel')}
            </Button>
            <Button
              onClick={handleConfirmReferralChange}
              disabled={!acknowledgedRisk || isUpdatingProfile}
              className="bg-amber-600 hover:bg-amber-700 text-white"
            >
              {isUpdatingProfile ? 'Saving...' : 'Confirm Change'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Help Drawer */}
      <HelpDrawer
        topic={drawerTopic}
        open={!!drawerTopic}
        onOpenChange={(open) => !open && setDrawerTopic(null)}
      />
    </div>
  )
}
