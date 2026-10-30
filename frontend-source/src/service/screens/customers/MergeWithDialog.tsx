import { useState } from 'react'
import { Search } from 'lucide-react'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { customersApi, customerTitle, type Customer } from '@service/api/customers'
import { identityDescription } from './helpers'
import { MergeCustomersDialog } from './MergeCustomersDialog'

/**
 * "Merge with…": finds the other customer by Siren number, store id or exact
 * email, then opens the merge with both side by side.
 */
export function MergeWithDialog({ customer, onClose, onMerged }: { customer: Customer; onClose: () => void; onMerged: (survivor: Customer) => void }) {
  const { translate } = useTranslation()
  const [search, setSearch] = useState('')
  const [results, setResults] = useState<Customer[] | null>(null)
  const [searching, setSearching] = useState(false)
  const [other, setOther] = useState<Customer | null>(null)

  const find = async () => {
    if (search.trim() === '') return
    setSearching(true)
    try {
      const list = await customersApi.list({ search, perPage: 10 })
      setResults(list.customers.filter((found) => found.id !== customer.id))
    } catch {
      setResults([])
    } finally {
      setSearching(false)
    }
  }

  if (other) {
    return <MergeCustomersDialog customers={[customer, other]} defaultSurvivorId={customer.id} onClose={onClose} onMerged={onMerged} />
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{translate('Merge with…')}</DialogTitle>
          <DialogDescription>{translate('Find the other customer by their customer number, a store ID or their exact email.')}</DialogDescription>
        </DialogHeader>
        <div className="flex gap-2">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <Input
              className="pl-9"
              aria-label={translate('Find a customer')}
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              onKeyDown={(e) => e.key === 'Enter' && find()}
            />
          </div>
          <Button variant="secondary" onClick={find} disabled={searching}>
            {translate('Find')}
          </Button>
        </div>
        {results !== null && (
          <ul className="max-h-64 space-y-2 overflow-y-auto">
            {results.length === 0 && <li className="text-sm text-muted-foreground">{translate('No other customer matches.')}</li>}
            {results.map((found) => (
              <li key={found.id}>
                <button type="button" className="w-full rounded-md border p-3 text-left hover:bg-muted" onClick={() => setOther(found)}>
                  <span className="block font-medium">
                    {customerTitle(found)} <span className="text-muted-foreground">({found.label})</span>
                  </span>
                  <span className="block text-sm text-muted-foreground">{found.identities.map(identityDescription).join(', ')}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {translate('Cancel')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
