import { useState } from 'react'
import { toast } from 'sonner'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { FormField } from '@service/components/form-field'
import { useTranslation } from '@service/i18n'
import { productsApi, type Product } from '@service/api/products'
import { knownIntegrations } from './integrationLabels'
import type { PropertyName } from './usePropertyNames'

/**
 * Adds a store's product Siren hasn't heard of yet, such as a Stripe product
 * that hasn't sold. Most products arrive on their own when a store saves or
 * sells them.
 */
export function AddProductDialog({
  propertyId,
  properties,
  onClose,
  onAdded,
}: {
  propertyId?: number
  properties: PropertyName[]
  onClose: () => void
  onAdded: (product: Product) => void
}) {
  const { translate } = useTranslation()
  const [store, setStore] = useState(propertyId !== undefined ? String(propertyId) : properties[0] ? String(properties[0].id) : '0')
  const [integration, setIntegration] = useState('')
  const [platformId, setPlatformId] = useState('')
  const [name, setName] = useState('')
  const [saving, setSaving] = useState(false)

  const ready = integration !== '' && platformId.trim() !== '' && name.trim() !== ''

  const save = async () => {
    setSaving(true)
    try {
      onAdded(await productsApi.add({ propertyId: Number(store), integration, platformId: platformId.trim(), name: name.trim() }))
      toast.success(translate('Product added.'))
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The product could not be added.'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{translate('Add product')}</DialogTitle>
          <DialogDescription>
            {translate('Products usually arrive when a store saves or sells them. Add one here when its store can’t send it yet.')}
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          {properties.length > 0 && propertyId === undefined && (
            <FormField label={translate('Store')} htmlFor="product-store" required>
              <Select value={store} onValueChange={setStore}>
                <SelectTrigger id="product-store">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {properties.map((property) => (
                    <SelectItem key={property.id} value={String(property.id)}>
                      {property.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>
          )}
          <FormField label={translate('Integration')} htmlFor="product-integration" required>
            <Select value={integration} onValueChange={setIntegration}>
              <SelectTrigger id="product-integration">
                <SelectValue placeholder={translate('Choose an integration')} />
              </SelectTrigger>
              <SelectContent>
                {knownIntegrations().map(([id, label]) => (
                  <SelectItem key={id} value={id}>
                    {label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormField>
          <FormField label={translate('Product ID at the store')} htmlFor="product-platform-id" required>
            <Input id="product-platform-id" value={platformId} onChange={(e) => setPlatformId(e.target.value)} maxLength={191} />
          </FormField>
          <FormField label={translate('Name')} htmlFor="product-name" required>
            <Input id="product-name" value={name} onChange={(e) => setName(e.target.value)} maxLength={255} />
          </FormField>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {translate('Cancel')}
          </Button>
          <Button onClick={save} disabled={!ready || saving}>
            {saving ? translate('Adding...') : translate('Add product')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
