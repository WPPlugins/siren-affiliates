import type { DistributorLineItemFilter } from '@core/types/distributor'
import type { LineItemFilter } from '@core/types/program'
import type { DistributorLineItemFilterValues, LineItemFilterValues } from './types'

/** A program's empty filter: every product counts. */
export const EMPTY_LINE_ITEM_FILTERS: LineItemFilterValues = {
  withTypes: [],
  withSkus: [],
  inCategories: [],
  collaboratorOwned: false,
}

/** A distributor's empty filter: every product counts. */
export const EMPTY_DISTRIBUTOR_LINE_ITEM_FILTERS: DistributorLineItemFilterValues = {
  withTypes: [],
  withSkus: [],
  inCategories: [],
  collaboratorOwned: false,
}

/**
 * Splits what the person typed in a comma separated field into a list:
 * "TRS-26-BLK, TRS-26-SND,," reads as `['TRS-26-BLK', 'TRS-26-SND']`. Each
 * value is trimmed, and blank values are dropped.
 */
export function splitCommaList(text: string): string[] {
  return text
    .split(',')
    .map((part) => part.trim())
    .filter((part) => part !== '')
}

function cleanList(list: string[] | undefined): string[] {
  return (list ?? []).map((item) => item.trim()).filter((item) => item !== '')
}

function readTypes(types: Array<'products' | 'subscriptions'> | undefined): LineItemFilterValues['withTypes'] {
  const kept = (types ?? []).filter((type) => type === 'products' || type === 'subscriptions')
  return kept.length === 2 ? [] : [...new Set(kept)]
}

function readValues(saved: LineItemFilter | DistributorLineItemFilter | null | undefined): LineItemFilterValues {
  return {
    withTypes: readTypes(saved?.withTypes),
    withSkus: cleanList(saved?.withSkus),
    inCategories: cleanList(saved?.inCategories),
    collaboratorOwned: saved?.collaboratorOwned === true,
  }
}

function writeValues(value: LineItemFilterValues): Required<LineItemFilter> {
  return {
    withTypes: readTypes(value.withTypes),
    withSkus: cleanList(value.withSkus),
    inCategories: cleanList(value.inCategories),
    collaboratorOwned: value.collaboratorOwned === true,
  }
}

/**
 * Reads a program's saved filter into the editor's values. Missing keys read
 * as empty, and blank SKUs and categories are dropped.
 */
export function lineItemFiltersFromRecord(saved: LineItemFilter | null | undefined): LineItemFilterValues {
  return readValues(saved)
}

/**
 * Reads a distributor's saved filter the same way, `collaboratorOwned`
 * included. A missing `collaboratorOwned` reads as false.
 */
export function distributorLineItemFiltersFromRecord(saved: DistributorLineItemFilter | null | undefined): DistributorLineItemFilterValues {
  return readValues(saved)
}

/**
 * What a program save sends as `lineItemFilters`. Every key is sent, an empty
 * list and `collaboratorOwned: false` included, so a cleared filter is cleared
 * on the server. Both product types, or neither, send `withTypes: []`,
 * meaning both.
 */
export function lineItemFiltersPayload(value: LineItemFilterValues): LineItemFilter {
  return writeValues(value)
}

/**
 * What a distributor save sends as `lineItemFilters`: `withTypes`,
 * `withSkus`, `inCategories` and `collaboratorOwned`, every one of them, and
 * no other key. The distributor routes clear a stored ownership filter when
 * `collaboratorOwned` is false or missing. Because the editor reads the saved
 * value and sends it back, a save keeps an ownership filter until the person
 * turns it off.
 */
export function distributorLineItemFiltersPayload(value: DistributorLineItemFilterValues): DistributorLineItemFilter {
  return writeValues(value)
}
