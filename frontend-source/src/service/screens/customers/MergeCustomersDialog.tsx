import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import {
  Button,
  Checkbox,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Label,
  RadioGroup,
  RadioGroupItem,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { COLLABORATOR_CONFLICT, customersApi, customerTitle, type Customer, type MergeConflict } from '@service/api/customers'
import { identityDescription, useCollaboratorNames } from './helpers'

interface MergeCustomersDialogProps {
  /** Every customer to merge, two or more. */
  customers: Customer[]
  /** The customer kept unless the merchant picks another. */
  defaultSurvivorId?: number
  onClose: () => void
  onMerged: (survivor: Customer) => void
}

/**
 * Merges customers the merchant knows are one person, from "Merge with…",
 * a suggestion or the bulk Merge.
 *
 * It lists every customer, identity and link that will move before the
 * merchant confirms. When the customers are linked to different
 * collaborators, it asks which links stay, with the earliest link picked
 * first, and merges nothing until the merchant answers.
 */
export function MergeCustomersDialog({ customers, defaultSurvivorId, onClose, onMerged }: MergeCustomersDialogProps) {
  const { translate } = useTranslation()
  const [survivorId, setSurvivorId] = useState<number>(defaultSurvivorId ?? customers[0]?.id ?? 0)
  const [conflicts, setConflicts] = useState<MergeConflict[] | null>(null)
  const [refusal, setRefusal] = useState<string | null>(null)
  const [kept, setKept] = useState<number[]>([])
  const [merging, setMerging] = useState(false)
  const nameOf = useCollaboratorNames(customers.flatMap((customer) => customer.collaboratorIds))

  const others = customers.filter((customer) => customer.id !== survivorId).map((customer) => customer.id)
  const othersKey = others.join(',')
  const linkQuestion = conflicts?.find((conflict) => conflict.key === COLLABORATOR_CONFLICT)

  useEffect(() => {
    let cancelled = false
    setConflicts(null)
    setRefusal(null)

    customersApi
      .previewMerge(survivorId, othersKey === '' ? [] : othersKey.split(',').map(Number))
      .then((found) => {
        if (cancelled) return
        setConflicts(found)
        const question = found.find((conflict) => conflict.key === COLLABORATOR_CONFLICT)
        // The earliest link first, as the lifetime filter credits first touch.
        setKept(question && question.options.length > 0 ? [question.options[0]] : [])
      })
      .catch((err) => {
        if (!cancelled) setRefusal(err instanceof Error ? err.message : translate('These customers can’t be merged.'))
      })

    return () => {
      cancelled = true
    }
  }, [survivorId, othersKey, translate])

  const merge = async () => {
    setMerging(true)
    try {
      const result = await customersApi.merge(survivorId, others, linkQuestion ? kept : undefined)
      toast.success(translate('Customers merged.'))
      onMerged(result.customer)
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The customers could not be merged.'))
    } finally {
      setMerging(false)
    }
  }

  const ready = conflicts !== null && refusal === null && (!linkQuestion || kept.length > 0)

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle className="flex items-center">
            {translate('Merge customers')}
            <HelpTooltip topic="customer-merge" side="right" />
          </DialogTitle>
          <DialogDescription>{translate('Choose the customer to keep. Everything below moves to it, and each visit stays its own.')}</DialogDescription>
        </DialogHeader>

        <fieldset className="space-y-2">
          <legend className="sr-only">{translate('Customer to keep')}</legend>
          <RadioGroup
            value={String(survivorId)}
            onValueChange={(value) => setSurvivorId(Number(value))}
            aria-label={translate('Customer to keep')}
          >
          {customers.map((customer) => (
            <label key={customer.id} htmlFor={`merge-survivor-${customer.id}`} className="flex cursor-pointer gap-3 rounded-md border p-3">
              <RadioGroupItem id={`merge-survivor-${customer.id}`} value={String(customer.id)} className="mt-1" />
              <span className="min-w-0 flex-1">
                <span className="block font-medium">
                  {customerTitle(customer)} <span className="text-muted-foreground">({customer.label})</span>
                  {survivorId === customer.id && <span className="ml-2 text-xs text-muted-foreground">{translate('Kept')}</span>}
                </span>
                <span className="block text-sm text-muted-foreground">
                  {customer.identities.map(identityDescription).join(', ') || translate('No identities')}
                </span>
                <span className="block text-sm text-muted-foreground">
                  {customer.collaboratorIds.length === 0
                    ? translate('Not linked')
                    : `${translate('Linked to')} ${customer.collaboratorIds.map(nameOf).join(', ')}`}
                </span>
              </span>
            </label>
          ))}
          </RadioGroup>
        </fieldset>

        {refusal && <p className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">{refusal}</p>}

        {linkQuestion && (
          <div className="space-y-2">
            <Label className="flex items-center">
              {translate('Which collaborators stay linked?')}
              <HelpTooltip topic="customer-links" side="right" />
            </Label>
            {linkQuestion.options.map((collaboratorId) => (
              <div key={collaboratorId} className="flex items-center gap-2">
                <Checkbox
                  id={`merge-keep-link-${collaboratorId}`}
                  checked={kept.includes(collaboratorId)}
                  onCheckedChange={(checked) =>
                    setKept((current) => (checked === true ? [...current, collaboratorId] : current.filter((id) => id !== collaboratorId)))
                  }
                />
                <Label htmlFor={`merge-keep-link-${collaboratorId}`} className="text-sm font-normal">
                  {nameOf(collaboratorId)}
                </Label>
              </div>
            ))}
            {kept.length > 1 && (
              <p className="text-sm text-muted-foreground">{translate('Each collaborator you keep earns from every later purchase.')}</p>
            )}
            {kept.length === 0 && <p className="text-sm text-destructive">{translate('Keep at least one collaborator.')}</p>}
          </div>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {translate('Cancel')}
          </Button>
          <Button onClick={merge} disabled={!ready || merging}>
            {merging ? translate('Merging…') : translate('Merge')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
