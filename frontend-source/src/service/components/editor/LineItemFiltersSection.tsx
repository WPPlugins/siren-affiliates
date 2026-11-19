import { useId, useState } from 'react'
import type { ReactNode } from 'react'
import { CategoryFilterNotice } from '@service/components/CategoryFilterNotice'
import { Input } from '@service/components/ui/input'
import { Label } from '@service/components/ui/label'
import { RadioGroup } from '@service/components/ui/radio-group'
import { useTranslation } from '@service/i18n'
import { OptionCard } from './OptionCard'
import { EMPTY_DISTRIBUTOR_LINE_ITEM_FILTERS, EMPTY_LINE_ITEM_FILTERS, splitCommaList } from './line-item-filters'
import type { DistributorLineItemFilterValues, LineItemFilterValues } from './types'

interface SharedProps {
  /**
   * `useCategoryFilterSupport().available`: false when no sales source sends
   * product categories, such as Stripe and Shopify. The category field then
   * hides, unless a category is saved.
   */
  categoriesSupported: boolean
}

/** A program's filter. */
export interface ProgramLineItemFiltersProps extends SharedProps {
  recordKind: 'program'
  value: LineItemFilterValues
  onChange: (value: LineItemFilterValues) => void
}

/** A distributor's filter. */
export interface DistributorLineItemFiltersProps extends SharedProps {
  recordKind: 'distributor'
  value: DistributorLineItemFilterValues
  onChange: (value: DistributorLineItemFilterValues) => void
}

export type LineItemFiltersSectionProps = ProgramLineItemFiltersProps | DistributorLineItemFiltersProps

/**
 * "Every product" or "Only products that match", then these filters.
 * Programs and distributors both use it.
 *
 * - "With any of these SKUs": a text field with the placeholder "Enter SKUs
 *   (comma-separated)". What the person types goes through `splitCommaList`
 *   into `withSkus`. The field keeps the typed text as it is, and shows a
 *   saved list joined with ", ".
 * - "In all of these categories": a text field with the placeholder "Enter
 *   category slugs (comma-separated)", read into `inCategories` the same way.
 *   When `categoriesSupported` is false and no category is saved, the field
 *   is hidden and `<CategoryFilterNotice inUse={false} />` shows in its
 *   place. When `categoriesSupported` is false and a category is saved, the
 *   field stays and `<CategoryFilterNotice inUse />` shows below it.
 * - The product type checkboxes, "Products" and "Subscriptions". Both start
 *   checked, and an empty `withTypes` reads as both.
 * - "Only products the collaborator owns", which sets `collaboratorOwned`,
 *   for programs and distributors alike.
 *
 * It opens on "Only products that match" when any filter is saved, ownership
 * included, and on "Every product" otherwise. Choosing "Every product" sends
 * the record's empty filter (EMPTY_LINE_ITEM_FILTERS or
 * EMPTY_DISTRIBUTOR_LINE_ITEM_FILTERS), so nothing narrows the sale. Every
 * label goes through `useTranslation()`.
 */
export function LineItemFiltersSection(props: LineItemFiltersSectionProps): ReactNode {
  const { value, categoriesSupported } = props
  const { translate } = useTranslation()
  const baseId = useId()

  const hasFilter =
    value.withTypes.length > 0 || value.withSkus.length > 0 || value.inCategories.length > 0 || value.collaboratorOwned
  const [narrowed, setNarrowed] = useState(hasFilter)
  const [skuText, setSkuText] = useState(value.withSkus.join(', '))
  const [categoryText, setCategoryText] = useState(value.inCategories.join(', '))
  const [seenSkus, setSeenSkus] = useState(value.withSkus)
  const [seenCategories, setSeenCategories] = useState(value.inCategories)

  // Show a list that changed from outside, but keep the text the person is typing.
  if (seenSkus !== value.withSkus) {
    setSeenSkus(value.withSkus)
    if (splitCommaList(skuText).join('\u0000') !== value.withSkus.join('\u0000')) setSkuText(value.withSkus.join(', '))
  }
  if (seenCategories !== value.inCategories) {
    setSeenCategories(value.inCategories)
    if (splitCommaList(categoryText).join('\u0000') !== value.inCategories.join('\u0000')) {
      setCategoryText(value.inCategories.join(', '))
    }
  }

  const change = (next: typeof value) => props.onChange(next)

  const chooseMode = (mode: string) => {
    if (mode === 'all') {
      setNarrowed(false)
      setSkuText('')
      setCategoryText('')
      change(props.recordKind === 'program' ? EMPTY_LINE_ITEM_FILTERS : EMPTY_DISTRIBUTOR_LINE_ITEM_FILTERS)
      return
    }
    setNarrowed(true)
  }

  const typeChecked = (type: 'products' | 'subscriptions') => value.withTypes.length === 0 || value.withTypes.includes(type)

  const toggleType = (type: 'products' | 'subscriptions', checked: boolean) => {
    const current = (['products', 'subscriptions'] as const).filter(typeChecked)
    const next = checked ? [...new Set([...current, type])] : current.filter((item) => item !== type)
    change({ ...value, withTypes: next.length === 2 ? [] : next.sort() })
  }

  const showNarrowed = narrowed || hasFilter
  const hideCategories = !categoriesSupported && value.inCategories.length === 0

  return (
    <div className="space-y-4">
      <RadioGroup value={showNarrowed ? 'match' : 'all'} onValueChange={chooseMode}>
        <OptionCard id={`${baseId}-all`} kind="radio" value="all" title={translate('Every product')} checked={!showNarrowed} />
        <OptionCard id={`${baseId}-match`} kind="radio" value="match" title={translate('Only products that match')} checked={showNarrowed} />
      </RadioGroup>

      {showNarrowed && (
        <div className="ml-6 space-y-4 border-l pl-4">
          <div className="space-y-2">
            <Label htmlFor={`${baseId}-skus`}>{translate('With any of these SKUs')}</Label>
            <Input
              id={`${baseId}-skus`}
              placeholder={translate('Enter SKUs (comma-separated)')}
              value={skuText}
              onChange={(event) => {
                setSkuText(event.target.value)
                change({ ...value, withSkus: splitCommaList(event.target.value) })
              }}
            />
          </div>

          {hideCategories ? (
            <CategoryFilterNotice inUse={false} />
          ) : (
            <div className="space-y-2">
              <Label htmlFor={`${baseId}-categories`}>{translate('In all of these categories')}</Label>
              <Input
                id={`${baseId}-categories`}
                placeholder={translate('Enter category slugs (comma-separated)')}
                value={categoryText}
                onChange={(event) => {
                  setCategoryText(event.target.value)
                  change({ ...value, inCategories: splitCommaList(event.target.value) })
                }}
              />
              {!categoriesSupported && <CategoryFilterNotice inUse />}
            </div>
          )}

          <div className="space-y-2">
            <OptionCard
              id={`${baseId}-products`}
              kind="checkbox"
              title={translate('Products')}
              checked={typeChecked('products')}
              onCheckedChange={(checked) => toggleType('products', checked)}
            />
            <OptionCard
              id={`${baseId}-subscriptions`}
              kind="checkbox"
              title={translate('Subscriptions')}
              checked={typeChecked('subscriptions')}
              onCheckedChange={(checked) => toggleType('subscriptions', checked)}
            />
          </div>

          <OptionCard
            id={`${baseId}-owned`}
            kind="checkbox"
            title={translate('Only products the collaborator owns')}
            checked={value.collaboratorOwned}
            onCheckedChange={(checked) => change({ ...value, collaboratorOwned: checked })}
          />
        </div>
      )}
    </div>
  )
}
