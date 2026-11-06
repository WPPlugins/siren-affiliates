import { collaboratorGroupsApi } from '@service/api/collaborator-groups'
import { distributorsApi } from '@service/api/distributors'
import { programsApi } from '@service/api/programs'
import type { CollaboratorImportResult, ImportJobSnapshot } from '@service/api/recipes'
import type { ImportRowResult, ImportSummary, ImportTypeDefinition } from '../../csv-import/types'
import { ChoicesStep, ExistingChoice } from './ChoicesStep'
import { canUseDistributors, canUseGroups } from './plan'
import { DEFAULT_CHOICES, buildCollaboratorRecipe, columnForField, type ImportChoices, type ImportLists, type NamedRecord } from './recipe'

/** How many records each list reads per request, and how many requests at most. */
const LIST_PAGE = 100
const LIST_PAGES = 20
const STATUSES = 'active,inactive,pending,draft'

async function readAll(fetchPage: (offset: number) => Promise<{ items: Array<{ id: number; name?: string | null }> }>): Promise<NamedRecord[]> {
  const all: NamedRecord[] = []
  for (let page = 0; page < LIST_PAGES; page++) {
    const { items } = await fetchPage(page * LIST_PAGE)
    all.push(...items.map((item) => ({ id: item.id, name: item.name ?? '' })))
    if (items.length < LIST_PAGE) break
  }
  return all
}

function noteText(note: CollaboratorImportResult['notes'][number]): string {
  return typeof note === 'string' ? note : note.message
}

/** The rows and counts a collaborators import reports, counted from the rows when the job has no summary. */
export function readCollaboratorResults(snapshot: ImportJobSnapshot): { results: ImportRowResult[]; summary: ImportSummary } {
  const results = (snapshot.collaboratorResults ?? []).map(
    (each): ImportRowResult => ({
      key: each.key,
      label: each.email,
      outcome: each.outcome,
      reason: each.reason,
      notes: (each.notes ?? []).map(noteText),
      emailed: each.emailed === 'queued',
    })
  )
  const count = (outcome: ImportRowResult['outcome']) => results.filter((each) => each.outcome === outcome).length
  const summary = snapshot.collaboratorSummary ?? {
    added: results.length > 0 ? count('added') : (snapshot.created?.collaborators?.length ?? 0),
    updated: count('updated'),
    skipped: count('skipped'),
    failed: count('failed'),
    emailed: results.filter((each) => each.emailed).length,
  }
  return { results, summary }
}

/**
 * Collaborators from a CSV file: one entry per row in the recipe's
 * collaborators stanza, matched to people already in Siren by email.
 */
export const collaboratorImport: ImportTypeDefinition<ImportChoices, ImportLists> = {
  type: 'collaborators',
  name: 'Collaborators',
  listPath: '/collaborators',
  description: 'People who promote your products and earn rewards, one per row with their email address.',
  nouns: { one: 'collaborator', many: 'collaborators', rowOne: 'person', rowMany: 'people' },
  fields: [
    {
      id: 'email',
      label: 'Email',
      synonyms: ['email', 'emailaddress', 'mail', 'useremail', 'emailid'],
      required: true,
      requiredMessage: 'Choose the column that holds each person’s email address.',
    },
    { id: 'firstName', label: 'First name', synonyms: ['firstname', 'first', 'givenname', 'fname', 'forename'] },
    { id: 'lastName', label: 'Last name', synonyms: ['lastname', 'last', 'surname', 'familyname', 'lname'] },
    {
      id: 'fullName',
      label: 'Full name',
      synonyms: ['name', 'fullname', 'displayname', 'collaborator', 'collaboratorname', 'affiliatename', 'partnername'],
    },
    {
      id: 'referralCode',
      label: 'Referral code',
      synonyms: ['ref', 'referral', 'referralcode', 'refcode', 'affiliatecode', 'code', 'trackingcode', 'trackingid', 'referralid'],
    },
    { id: 'coupons', label: 'Coupon codes', synonyms: ['coupon', 'coupons', 'couponcode', 'couponcodes', 'discountcode', 'discountcodes'], multi: true },
    { id: 'programs', label: 'Programs', synonyms: ['program', 'programs', 'programname', 'programnames'], multi: true },
    { id: 'distributors', label: 'Distributors', synonyms: ['distributor', 'distributors'], multi: true },
    { id: 'groups', label: 'Groups', synonyms: ['group', 'groups', 'collaboratorgroup', 'collaboratorgroups'], multi: true },
    { id: 'status', label: 'Status', synonyms: ['status', 'state'], hint: 'Status takes active or pending.' },
  ],
  customFields: true,
  hiddenFields: (planAllows) => [...(canUseDistributors(planAllows) ? [] : ['distributors']), ...(canUseGroups(planAllows) ? [] : ['groups'])],
  defaultChoices: DEFAULT_CHOICES,
  emptyLookups: { programs: [], distributors: [], groups: [] },
  loadLookups: async (planAllows) => {
    const [programs, distributors, groups] = await Promise.all([
      readAll((offset) => programsApi.list({ offset, number: LIST_PAGE, status: STATUSES, fields: ['id', 'name'] })).catch(() => []),
      canUseDistributors(planAllows)
        ? readAll((offset) => distributorsApi.list({ offset, number: LIST_PAGE, status: STATUSES })).catch(() => [])
        : Promise.resolve([]),
      canUseGroups(planAllows) ? readAll((offset) => collaboratorGroupsApi.list({ offset, number: LIST_PAGE })).catch(() => []) : Promise.resolve([]),
    ])
    return { programs, distributors, groups }
  },
  buildRecipe: buildCollaboratorRecipe,
  columnForField,
  labelField: 'email',
  ChoicesStep,
  ExistingChoice,
  importCount: (counts, choices) => counts.added + (choices.onExisting === 'update' ? counts.existing : 0),
  emails: {
    sends: (choices) => choices.mode === 'invite' || choices.sendEmail,
    probe: (recipe, key) => {
      const entry = recipe.collaborators?.[key]
      return entry ? { ...recipe, collaborators: { [key]: { ...entry, invitation: { statusOnAccept: 'active' }, onExisting: 'skip' } } } : recipe
    },
  },
  readResults: readCollaboratorResults,
}
