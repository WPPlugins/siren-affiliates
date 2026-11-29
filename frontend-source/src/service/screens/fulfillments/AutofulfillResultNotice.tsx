import { X } from 'lucide-react'
import type { AutofulfillResult, AutofulfillSkipReason } from '@core/types/fulfillment'
import { useTranslation } from '@service/i18n'
import { Button } from '@service/components/ui'

/** The order the reasons are listed in, most common first. */
const REASON_ORDER: AutofulfillSkipReason[] = [
  'noAutofulfiller',
  'alreadyPaid',
  'processing',
  'notInPlan',
  'waitingOnCollaborator',
  'collaboratorNotYetActive',
  'collaboratorNeverActive',
  'collaboratorGone',
  'dispatchFailed',
]

interface AutofulfillResultNoticeProps {
  result: AutofulfillResult
  onDismiss: () => void
}

/**
 * Says what sending payouts automatically did: how many payouts went to the
 * payout provider, and how many were left and why.
 */
export function AutofulfillResultNotice({ result, onDismiss }: AutofulfillResultNoticeProps) {
  const { translate, translatePlural } = useTranslation()

  const reasonLabels: Record<AutofulfillSkipReason, string> = {
    noAutofulfiller: translate('No automatic payout method for the currency. Pay these with the CSV export.'),
    alreadyPaid: translate('Already paid'),
    processing: translate('Already being sent'),
    notInPlan: translate('The payout method is not part of your plan'),
    collaboratorGone: translate('The collaborator is in the trash or deleted'),
    waitingOnCollaborator: translate("Waiting on the collaborator's setup. Siren sends these once they finish."),
    collaboratorNotYetActive: translate("The collaborator isn't active yet. Siren sends these once they are."),
    collaboratorNeverActive: translate("The collaborator was turned away before they were ever active, so Siren doesn't send these."),
    dispatchFailed: translate('Could not be queued. Try again.'),
  }

  const skippedTotal = result.skipped.length
  const counts = REASON_ORDER
    .map((reason) => ({ reason, count: result.skippedCounts[reason] ?? 0 }))
    .filter(({ count }) => count > 0)

  return (
    <div
      role="status"
      data-testid="autofulfill-result"
      className="mb-4 flex items-start gap-3 rounded-md border bg-muted/30 p-4 text-sm"
    >
      <div className="flex-1 space-y-2">
        <p className="font-medium">
          {result.dispatched > 0
            ? translatePlural('%d payout is being sent.', '%d payouts are being sent.', result.dispatched)
              .replace('%d', String(result.dispatched))
            : translate('No payouts were sent.')}
          {result.dispatched > 0 && ` ${translate('Reload in a moment to see them marked paid.')}`}
        </p>
        {skippedTotal > 0 && (
          <div>
            <p>
              {translatePlural('%d payout was not sent:', '%d payouts were not sent:', skippedTotal)
                .replace('%d', String(skippedTotal))}
            </p>
            <ul className="mt-1 list-disc pl-5 text-muted-foreground">
              {counts.map(({ reason, count }) => (
                <li key={reason} data-testid={`autofulfill-skipped-${reason}`}>
                  {reasonLabels[reason]}: {count}
                </li>
              ))}
            </ul>
          </div>
        )}
      </div>
      <Button variant="ghost" size="icon" onClick={onDismiss} aria-label={translate('Dismiss')}>
        <X className="h-4 w-4" />
      </Button>
    </div>
  )
}
