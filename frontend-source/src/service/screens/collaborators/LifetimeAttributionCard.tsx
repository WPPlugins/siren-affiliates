import { useState } from 'react'
import type { Opportunity } from '@core/types/opportunity'
import { useTranslation } from '@service/i18n'
import { HelpTooltip } from '@service/components/help'
import { PlanUpgradeNotice } from '@service/components/plan-upgrade-notice'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Checkbox,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Label,
  LoadingSpinner,
} from '@service/components/ui'

interface LifetimeAttributionCardProps {
  /** The collaborator whose customers are listed. */
  collaboratorId: number
  /** The customers this collaborator owns. */
  customers: Opportunity[]
  isLoading: boolean
  /**
   * Whether the plan lets the merchant unlink customers. A plan below Plus
   * still sees the customers, who keep crediting the collaborator, with the
   * Plus upgrade notice in place of Remove.
   */
  canRemove?: boolean
  /** Unbinds the collaborator from the customer, rejecting their unpaid obligations from it when asked. */
  onRemove: (customerId: number, collaboratorId: number, rejectObligations: boolean) => Promise<void>
}

/**
 * The customers credited to a collaborator on every future purchase.
 *
 * Remove asks first, and offers to reject the collaborator's unpaid obligations from that
 * customer in the same step, as the WordPress profile screen does. Leaving the box clear
 * keeps them.
 */
export function LifetimeAttributionCard({ collaboratorId, customers, isLoading, canRemove = true, onRemove }: LifetimeAttributionCardProps) {
  const { translate } = useTranslation()
  const [removing, setRemoving] = useState<Opportunity | null>(null)
  const [rejectObligations, setRejectObligations] = useState(false)
  const [submitting, setSubmitting] = useState(false)

  const label = (customer: Opportunity) => customer.displayLabel || `Customer #${customer.id}`

  const close = () => {
    setRemoving(null)
    setRejectObligations(false)
  }

  const confirm = async () => {
    if (!removing) {
      return
    }

    setSubmitting(true)
    try {
      await onRemove(removing.id, collaboratorId, rejectObligations)
    } finally {
      setSubmitting(false)
      close()
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center">
          {translate('Lifetime Attribution')}
          <HelpTooltip topic="lifetime-attribution" side="right" />
        </CardTitle>
        <CardDescription>{translate('Customers linked to this collaborator')}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {isLoading ? (
          <div className="flex justify-center py-4">
            <LoadingSpinner size={32} label="" />
          </div>
        ) : customers.length > 0 ? (
          <ul className="space-y-2">
            {customers.map((customer) => (
              <li key={customer.id} className="flex items-center justify-between gap-2">
                <span className="truncate">{label(customer)}</span>
                {canRemove && (
                  <Button variant="outline" size="sm" onClick={() => setRemoving(customer)}>
                    {translate('Remove')}
                  </Button>
                )}
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-muted-foreground text-sm">{translate('No customers attributed to this collaborator yet')}</p>
        )}
        {!canRemove && <PlanUpgradeNotice feature={translate('lifetime customer links')} plan="plus" />}
      </CardContent>

      <Dialog open={removing !== null} onOpenChange={(open) => { if (!open) close() }}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>{translate('Remove customer?')}</DialogTitle>
            <DialogDescription>
              {removing ? translate('%s stops crediting this collaborator on future purchases.').replace('%s', label(removing)) : null}
            </DialogDescription>
          </DialogHeader>
          <div className="flex items-center space-x-2">
            <Checkbox
              id="lifetime-attribution-reject-obligations"
              checked={rejectObligations}
              onCheckedChange={(checked) => setRejectObligations(checked === true)}
            />
            <Label htmlFor="lifetime-attribution-reject-obligations" className="text-sm font-normal cursor-pointer">
              {translate('Reject unpaid obligations from this customer')}
            </Label>
            <HelpTooltip topic="customer-reject-obligations-on-remove" side="right" />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={close} disabled={submitting}>
              {translate('Cancel')}
            </Button>
            <Button variant="destructive" onClick={confirm} disabled={submitting}>
              {submitting ? translate('Removing...') : translate('Remove')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </Card>
  )
}
