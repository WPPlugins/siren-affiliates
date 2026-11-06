import { propertiesApi } from '@service/api/properties'
import type { ImportJobSnapshot, ProductImportResult } from '@service/api/recipes'
import type { ImportRowResult, ImportSummary, ImportTypeDefinition } from '../../csv-import/types'
import { columnOf } from '../../csv-import/mapping'
import { ProductChoicesStep, ProductExistingChoice } from './ChoicesStep'
import { canSetOwners } from './plan'
import { DEFAULT_PRODUCT_CHOICES, buildProductRecipe, columnForProductField, type ProductChoices, type ProductLookups } from './recipe'

/** Headers for what Siren doesn't keep about a product. Each store keeps them. */
const NOT_KEPT = ['price', 'prices', 'regularprice', 'saleprice', 'cost', 'category', 'categories', 'productcategory', 'productcategories']

function noteText(note: ProductImportResult['notes'][number]): string {
  return typeof note === 'string' ? note : note.message
}

/** The rows and counts a products import reports, counted from the rows when the job has no summary. */
export function readProductResults(snapshot: ImportJobSnapshot): { results: ImportRowResult[]; summary: ImportSummary } {
  const results = (snapshot.productResults ?? []).map(
    (each): ImportRowResult => ({ key: each.key, label: each.label, outcome: each.outcome, reason: each.reason, notes: (each.notes ?? []).map(noteText) })
  )
  const count = (outcome: ImportRowResult['outcome']) => results.filter((each) => each.outcome === outcome).length
  const summary = snapshot.productSummary ?? { added: count('added'), updated: count('updated'), skipped: count('skipped'), failed: count('failed') }
  return { results, summary: { ...summary, emailed: 0 } }
}

/**
 * Products from a CSV file: one entry per row in the recipe's products
 * stanza. Each row names a product by SKU, or by its store's id with the
 * integration, and can rename it and set its owners. Products come from
 * stores, so a SKU no store sent never makes one.
 */
export const productImport: ImportTypeDefinition<ProductChoices, ProductLookups> = {
  type: 'products',
  name: 'Products',
  description: 'Products your stores sell, one per row with its SKU or its store product ID.',
  listPath: '/products',
  nouns: { one: 'product', many: 'products', rowOne: 'product', rowMany: 'products' },
  fields: [
    { id: 'name', label: 'Product name', synonyms: ['productname', 'name', 'product', 'title', 'producttitle', 'itemname'] },
    { id: 'sku', label: 'SKU', synonyms: ['sku', 'productsku', 'itemsku', 'skucode'] },
    {
      id: 'platformId',
      label: 'Store product ID',
      synonyms: ['storeproductid', 'productid', 'platformid', 'externalid', 'postid', 'shopifyid', 'shopifyproductid', 'stripeproductid', 'id'],
    },
    { id: 'integration', label: 'Integration', synonyms: ['integration', 'platform', 'storetype', 'channel'] },
    { id: 'store', label: 'Store', synonyms: ['store', 'storename', 'shop', 'property', 'propertyname', 'storeid', 'propertyid', 'site'] },
    {
      id: 'owners',
      label: 'Owners',
      synonyms: ['owner', 'owners', 'owneremail', 'owneremails', 'ownercode', 'ownerreferralcode', 'productowner', 'productowners', 'collaborator', 'collaborators', 'collaboratoremail'],
      hint: 'Owners take email addresses or referral codes, up to 10 a product, separated by commas or semicolons.',
    },
  ],
  customFields: false,
  hiddenFields: (planAllows) => (canSetOwners(planAllows) ? [] : ['owners']),
  defaultChoices: DEFAULT_PRODUCT_CHOICES,
  emptyLookups: { stores: [] },
  loadLookups: async () => {
    const properties = await propertiesApi.list().catch(() => [])
    return { stores: properties.map((property) => ({ id: property.id, name: property.name || property.siteUrl || `#${property.id}` })) }
  },
  buildRecipe: buildProductRecipe,
  columnForField: columnForProductField,
  labelField: 'sku',
  resultLabelHeader: 'product',
  countLabels: { added: 'New listings', existing: 'Products to update' },
  mappingProblems: (_headers, mapping) =>
    columnOf(mapping, 'sku') !== undefined || (columnOf(mapping, 'platformId') !== undefined && columnOf(mapping, 'integration') !== undefined)
      ? []
      : ['Choose the column that holds each product’s SKU, or the columns for its store product ID and integration.'],
  mappingNote: (headers) =>
    headers.some((header) => NOT_KEPT.includes(header.toLowerCase().replace(/[^a-z0-9]/g, '')))
      ? 'Siren doesn’t keep prices or categories. Your store keeps those.'
      : null,
  ChoicesStep: ProductChoicesStep,
  ExistingChoice: ProductExistingChoice,
  importCount: (counts, choices) => counts.added + (choices.onExisting === 'update' ? counts.existing : 0),
  readResults: readProductResults,
}
