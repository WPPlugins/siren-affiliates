import type { ProductDefinition, ProductOwnerReference } from '@service/api/recipes'
import type { CsvRow } from '../../csv-import/csv'
import { columnForFieldId, columnOf } from '../../csv-import/mapping'
import { rowKey, splitList } from '../../csv-import/rows'
import type { BuildInput, BuiltRecipe, ColumnMapping, RowProblem } from '../../csv-import/types'
import { knownIntegrations } from '../integrationLabels'

/** A store a name or id in the file can point to. */
export interface StoreRecord {
  id: number
  name: string
}

export interface ProductLookups {
  stores: StoreRecord[]
}

/** What every product in the file gets, chosen once for the whole import. */
export interface ProductChoices {
  /** Make the file's owners each product's whole list, or add them to the owners it has. */
  ownersMode: 'replace' | 'add'
  /** Products Siren already has. */
  onExisting: 'update' | 'skip'
}

export const DEFAULT_PRODUCT_CHOICES: ProductChoices = { ownersMode: 'replace', onExisting: 'update' }

/** The most owners a product may have, as the server allows. */
export const MAX_OWNERS = 10
const MAX_SKU = 255
const MAX_PLATFORM_ID = 191
const MAX_NAME = 255
const MAX_INTEGRATION = 50

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

/** An integration as the file names it, by id or by name, turned into its id. Null when it names none. */
export function integrationId(cell: string): string | null {
  const wanted = cell.trim().toLowerCase()
  if (wanted === '') return null
  for (const [id, label] of knownIntegrations()) {
    if (id === wanted || label.toLowerCase() === wanted) return id
  }
  // An integration Siren has no name for still goes by its id.
  return /^[a-z0-9_]+$/.test(wanted) ? wanted : null
}

/** A store as the file names it, by id or by name. Null when it names none. */
export function storeId(cell: string, stores: StoreRecord[]): number | null {
  const wanted = cell.trim().toLowerCase()
  const byName = stores.find((store) => store.name.trim().toLowerCase() === wanted)
  if (byName) return byName.id
  const byId = /^\d+$/.test(wanted) ? stores.find((store) => store.id === Number(wanted)) : undefined
  return byId ? byId.id : null
}

/** An owners cell: emails and referral codes, separated by commas or semicolons. */
export function ownerReferences(cell: string): ProductOwnerReference[] {
  return splitList(cell).map((value) => (value.includes('@') ? { email: value } : { referralCode: value }))
}

/**
 * Turns the file into a products recipe, one entry per row keyed by its
 * spreadsheet line. Each row names a product by its SKU, or by its store's id
 * with the integration. Store names become ids from the org's stores. A row
 * with a problem stays out of the recipe, and its problems come back by row
 * key, so the screen can show them where the merchant fixes them.
 */
export function buildProductRecipe({ fileName, rows, mapping, choices, lookups }: BuildInput<ProductChoices, ProductLookups>): BuiltRecipe {
  const cell = (row: CsvRow, field: string) => {
    const column = columnOf(mapping, field)
    return column === undefined ? '' : (row.cells[column] ?? '').trim()
  }
  const seen = new Map<string, number>()
  const rowProblems: Record<string, RowProblem[]> = {}
  const products: Record<string, ProductDefinition> = {}
  const keys: string[] = []

  for (const row of rows) {
    const key = rowKey(row.line)
    const problems: RowProblem[] = []
    const problem = (field: string, text: string, column = columnOf(mapping, field)) =>
      problems.push(column === undefined ? { field, message: text } : { field, message: text, column })

    const sku = cell(row, 'sku')
    const platformId = cell(row, 'platformId')
    const integrationCell = cell(row, 'integration')
    const name = cell(row, 'name')
    const storeCell = cell(row, 'store')

    const integration = integrationCell === '' ? null : integrationId(integrationCell)
    if (integrationCell !== '' && integration === null) problem('integration', `There is no integration named ${integrationCell}.`)

    if (sku === '' && platformId === '') {
      problem('sku', 'Add a SKU, or a store product ID and its integration.', columnOf(mapping, 'sku') ?? columnOf(mapping, 'platformId'))
    } else if (sku === '' && integrationCell === '') {
      problem('integration', `Add the integration for store product ID ${platformId}, such as wc or shopify.`, columnOf(mapping, 'integration') ?? columnOf(mapping, 'platformId'))
    }

    if (sku.length > MAX_SKU) problem('sku', `A SKU can be up to ${MAX_SKU} characters.`)
    if (platformId.length > MAX_PLATFORM_ID) problem('platformId', `A store product ID can be up to ${MAX_PLATFORM_ID} characters.`)
    if (name.length > MAX_NAME) problem('name', `A product name can be up to ${MAX_NAME} characters.`)
    if (integration !== null && integration.length > MAX_INTEGRATION) problem('integration', `An integration can be up to ${MAX_INTEGRATION} characters.`)

    let propertyId: number | null = null
    if (storeCell !== '') {
      propertyId = storeId(storeCell, lookups.stores)
      if (propertyId === null) problem('store', `There is no store named ${storeCell}.`)
    }

    const owners = ownerReferences(cell(row, 'owners'))
    if (owners.length > MAX_OWNERS) {
      problem('owners', `A product can have up to ${MAX_OWNERS} owners. This row lists ${owners.length}.`)
    }
    for (const owner of owners) {
      if ('email' in owner && !EMAIL_PATTERN.test(owner.email)) problem('owners', `${owner.email} is not an email address.`)
    }

    // The same product twice in one file.
    const identity =
      platformId !== '' && integration !== null
        ? `id:${integration}:${platformId}:${propertyId ?? 0}`
        : sku !== ''
          ? `sku:${sku.toLowerCase()}:${propertyId ?? ''}:${integration ?? ''}`
          : null
    if (identity !== null) {
      const earlier = seen.get(identity)
      if (earlier !== undefined) problem(platformId !== '' ? 'platformId' : 'sku', `Row ${earlier} names this product too. Drop one of them.`)
      else seen.set(identity, row.line)
    }

    if (problems.length > 0) {
      rowProblems[key] = problems
      continue
    }

    // Blank cells leave their keys out, and owners only go when there are some.
    const entry: ProductDefinition = { onExisting: choices.onExisting }
    if (sku !== '') entry.sku = sku
    if (platformId !== '') entry.platformId = platformId
    if (integration !== null) entry.integration = integration
    if (propertyId !== null) entry.propertyId = propertyId
    if (name !== '') entry.name = name
    if (owners.length > 0) {
      entry.owners = owners
      if (choices.ownersMode === 'add') entry.ownersMode = 'add'
    }

    products[key] = entry
    keys.push(key)
  }

  return {
    recipe: { version: 1, name: `Products from ${fileName}`, description: 'Imported from a CSV file.', products },
    rowProblems,
    keys,
  }
}

/** Server field names that mean a products field, beyond the field ids themselves. */
const FIELD_ALIASES: Record<string, string[]> = {
  propertyId: ['store'],
  property: ['store'],
  owner: ['owners'],
  platform: ['platformId'],
}

/** The column a problem's field is fixed in, for problems the server finds. */
export function columnForProductField(field: string, mapping: ColumnMapping[]): number | undefined {
  for (const wanted of FIELD_ALIASES[field] ?? []) {
    const column = columnOf(mapping, wanted)
    if (column !== undefined) return column
  }
  return columnForFieldId(field, mapping) ?? (field.startsWith('owners') ? columnOf(mapping, 'owners') : undefined)
}
