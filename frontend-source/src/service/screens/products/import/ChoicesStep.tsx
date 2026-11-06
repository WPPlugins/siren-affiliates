import { Label, RadioGroup, RadioGroupItem } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { ImportChoicesStepProps } from '../../csv-import/types'
import { canSetOwners } from './plan'
import type { ProductChoices, ProductLookups } from './recipe'

function Choice({ value, id, label, detail }: { value: string; id: string; label: string; detail?: string }) {
  return (
    <div className="flex items-start space-x-2">
      <RadioGroupItem value={value} id={id} className="mt-0.5" />
      <Label htmlFor={id} className="font-normal leading-snug">
        <span className="block">{label}</span>
        {detail && <span className="block text-sm text-muted-foreground">{detail}</span>}
      </Label>
    </div>
  )
}

/** What happens to products already in Siren. */
function OnExistingChoice({ value, onChange, idPrefix }: { value: ProductChoices['onExisting']; onChange: (value: ProductChoices['onExisting']) => void; idPrefix: string }) {
  const { translate } = useTranslation()
  return (
    <RadioGroup value={value} onValueChange={(next) => onChange(next === 'skip' ? 'skip' : 'update')} aria-label={translate('Products already in Siren')}>
      <Choice value="update" id={`${idPrefix}Update`} label={translate('Update them')} detail={translate('Their name and owners change to match the file.')} />
      <Choice value="skip" id={`${idPrefix}Skip`} label={translate('Leave them as they are')} />
    </RadioGroup>
  )
}

/** Beside the count of products to update on the check screen. */
export function ProductExistingChoice({ choices, onChange }: { choices: ProductChoices; onChange: (patch: Partial<ProductChoices>) => void }) {
  return <OnExistingChoice value={choices.onExisting} onChange={(onExisting) => onChange({ onExisting })} idPrefix="previewProductExisting" />
}

/** What happens to the owners a product has, and to products already in Siren. */
export function ProductChoicesStep({ choices, onChange, planAllows }: ImportChoicesStepProps<ProductChoices, ProductLookups>) {
  const { translate } = useTranslation()
  const owners = canSetOwners(planAllows)

  return (
    <div className="space-y-8">
      {owners ? (
        <fieldset className="space-y-3">
          <legend className="text-sm font-medium">{translate('Owners in your file')}</legend>
          <RadioGroup value={choices.ownersMode} onValueChange={(value) => onChange({ ownersMode: value === 'add' ? 'add' : 'replace' })}>
            <Choice value="replace" id="importOwnersReplace" label={translate('Replace the owners a product has')} detail={translate('The file’s owners become the whole list.')} />
            <Choice value="add" id="importOwnersAdd" label={translate('Add to them')} detail={translate('Owners a product has stay, up to 10 in all.')} />
          </RadioGroup>
          <p className="text-xs text-muted-foreground">{translate('A row with no owners leaves its product’s owners as they are.')}</p>
        </fieldset>
      ) : (
        <p className="text-sm text-muted-foreground">{translate('Owners need a plan with product ownership, so this import leaves them out.')}</p>
      )}

      <fieldset className="space-y-3">
        <legend className="text-sm font-medium">{translate('Products already in Siren')}</legend>
        <p className="text-xs text-muted-foreground">{translate('Siren matches products by their store product ID, or by SKU.')}</p>
        <OnExistingChoice value={choices.onExisting} onChange={(onExisting) => onChange({ onExisting })} idPrefix="importProductExisting" />
      </fieldset>
    </div>
  )
}
