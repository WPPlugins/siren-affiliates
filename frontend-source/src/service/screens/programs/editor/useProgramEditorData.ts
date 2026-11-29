import { useCallback, useEffect, useMemo, useState } from 'react'
import type { Collaborator } from '@core/types/collaborator'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import type { ProgramGroup } from '@core/types/program-group'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'
import { formatMoney } from '@core/utils/currency'
import type { EarnerSelection } from '@service/components/editor/earners'
import { collaboratorGroupChoiceOf } from '@service/components/editor/earners'
import type { EditorTranslation } from '@service/components/editor/types'
import { useStagedMembership } from '@service/components/staged-membership'
import { usePlatform } from '@service/contexts/platform'
import { useCategoryFilterSupport } from '@service/hooks/useCategoryFilterSupport'
import { useSaleRules } from '@service/hooks/useSaleRules'
import { saleRuleSentencesOn } from '@service/api/sale-rules'
import { fill } from '@service/i18n/text'
import { useCollaboratorGroupsStore } from '@service/stores/collaborator-groups'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { useEngagementCalculationsStore } from '@service/stores/engagement-calculations'
import { useRegistryStore } from '@service/stores/registries'
import type { ProgramSummaryLookups } from './programSections'

const CANDIDATE_STATUS = 'active,inactive,pending'

/** Lower case phrases for the engagement types the app ships, as a closed sentence reads them. */
const ENGAGEMENT_PHRASE_SOURCES: Record<string, string> = {
  referredSiteVisit: 'a visit through a referral link',
  boundPostUsed: 'a visit to a blog post',
  collaboratorProductSold: 'a sale of a collaborator product',
  manual: 'a credit you add by hand',
  collaboratorFormSubmitted: 'a form a collaborator shares',
  boundCouponUsed: 'a coupon code',
}

/** The plain title of each attribution choice the app ships. */
const RESOLVER_TITLE_SOURCES: Record<string, string> = {
  newestBindingWins: 'The most recent one',
  oldestBindingWins: 'The first one',
  EveryBindingWins: 'All of them, each in full',
  evenlySharedPool: 'All of them, equally',
  performanceSharedPool: 'All of them, by score',
  topScoreWins: 'The one with the highest score',
}

/**
 * Everything the program create wizard reads from the app's stores: the
 * registries, the collaborators and their groups, the program groups, the
 * plan, and the staged collaborator picks. The wizard calls it once, so a
 * step offers the same options the edit screen does.
 */
export function useProgramEditorData(earners: EarnerSelection) {
  const { planAllows, isWordPress } = usePlatform()
  const canUseCustomerFilters = planAllows('customer-suppression-filters')
  const shipsCustomerFilters = Boolean(import.meta.env.FEATURE_CUSTOMER_FILTERS)
  const showsCustomerFiltersPrompt = Boolean(import.meta.env.FEATURE_CUSTOMER_FILTERS_PROMPT)
  const canLinkCustomers = planAllows('customer-linking')
  const cascadeAllowed = planAllows('reporting-line-overrides')
  const hasCollaboratorGroups = Boolean(import.meta.env.FEATURE_COLLABORATOR_GROUPS)
  const supportsProgramGroups = Boolean(import.meta.env.FEATURE_PROGRAM_GROUPS)
  const categoryFilterSupport = useCategoryFilterSupport()
  const saleRules = useSaleRules()

  const registry = useRegistryStore()
  const {
    currencies,
    engagementTypes,
    incentiveTypes,
    incentiveResolvers,
    transactionCompilers,
    conversionTypes,
    postConversionActionTypes,
    engagementFilterTypes,
    isLoading: currenciesLoading,
    hasLoaded: currenciesLoaded,
    loadingStates,
    fetchCurrencies,
    fetchEngagementTypes,
    fetchIncentiveTypes,
    fetchIncentiveResolvers,
    fetchTransactionCompilers,
    fetchConversionTypes,
    fetchPostConversionActionTypes,
    fetchEngagementFilterTypes,
  } = registry
  const { options: engagementCalculationOptions, hasLoaded: engagementCalcsLoaded, fetch: fetchEngagementCalculations } = useEngagementCalculationsStore()

  const { items: collaboratorGroups, structures: groupStructures, fetchList: fetchCollaboratorGroups, fetchStructures: fetchGroupStructures } =
    useCollaboratorGroupsStore()
  const {
    items: candidates,
    total: candidateTotal,
    page: candidatePage,
    perPage: candidatePerPage,
    totalPages: candidateTotalPages,
    isLoading: candidatesLoading,
    fetchList: fetchCandidates,
  } = useCollaboratorsStore()
  const staged = useStagedMembership<Collaborator>({ getCandidateStagingId: (collaborator) => collaborator.id })

  const [programGroups, setProgramGroups] = useState<ProgramGroup[]>([])
  const [programGroupsLoading, setProgramGroupsLoading] = useState(false)
  const [programGroupsFailed, setProgramGroupsFailed] = useState(false)

  // Load each registry once, as the wizard opens.
  useEffect(() => {
    if (!loadingStates.engagementTypes) fetchEngagementTypes()
    if (!engagementCalcsLoaded) fetchEngagementCalculations()
    if (!loadingStates.incentiveTypes) fetchIncentiveTypes()
    if (!loadingStates.incentiveResolvers) fetchIncentiveResolvers()
    if (!loadingStates.transactionCompilers) fetchTransactionCompilers()
    if (!loadingStates.conversionTypes) fetchConversionTypes()
    if (!loadingStates.postConversionActionTypes) fetchPostConversionActionTypes()
    if (shipsCustomerFilters && canUseCustomerFilters && !loadingStates.engagementFilterTypes) fetchEngagementFilterTypes()
    if (!currenciesLoaded && !currenciesLoading) fetchCurrencies()
    // eslint-disable-next-line react-hooks/exhaustive-deps -- Once, on mount. A registry that answers late must not start another request.
  }, [])

  useEffect(() => {
    // Editions without collaborator groups don't register these endpoints, so asking would 404.
    if (hasCollaboratorGroups) {
      fetchCollaboratorGroups({ page: 1, perPage: 200 })
      fetchGroupStructures()
    }
    fetchCandidates({ page: 1, perPage: 200, status: CANDIDATE_STATUS })
  }, [hasCollaboratorGroups, fetchCollaboratorGroups, fetchGroupStructures, fetchCandidates])

  useEffect(() => {
    if (!supportsProgramGroups) return

    let cancelled = false
    setProgramGroupsLoading(true)
    setProgramGroupsFailed(false)
    void import('@service/api/program-groups')
      .then(({ programGroupsApi }) => programGroupsApi.list({ perPage: 100, status: 'active,inactive,pending,draft' }))
      .then((response) => {
        if (!cancelled) setProgramGroups(response.items)
      })
      .catch((error: unknown) => {
        if (cancelled) return
        console.error('[Siren] Program groups could not be loaded.', error)
        setProgramGroups([])
        setProgramGroupsFailed(true)
      })
      .finally(() => {
        if (!cancelled) setProgramGroupsLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [supportsProgramGroups])

  const boundGroup = useMemo(
    () => (earners.mode === 'group' && earners.collaboratorGroupId !== null ? (collaboratorGroups.find((group) => group.id === earners.collaboratorGroupId) ?? null) : null),
    [earners.mode, earners.collaboratorGroupId, collaboratorGroups],
  )
  const groupChoice = collaboratorGroupChoiceOf(earners)
  const draftStructure = groupChoice.kind === 'new' || groupChoice.kind === 'change' ? groupChoice.draft.structure : null
  const groupStructure = draftStructure ?? boundGroup?.structure ?? null
  const boundStructure = groupStructure ? (groupStructures.find((structure) => structure.id === groupStructure) ?? null) : null
  const earnerSource = {
    collaboratorGroupId: earners.mode === 'group' && groupChoice.kind !== 'none' ? (boundGroup?.id ?? earners.collaboratorGroupId ?? 0) : null,
    groupStructure,
  }

  const conversionTypesByIncentive = useMemo(() => {
    const map: Record<string, string[]> = {}
    conversionTypes.forEach((conversionType) => {
      conversionType.supportedIncentives?.forEach((incentiveId) => {
        if (!map[incentiveId]) map[incentiveId] = []
        map[incentiveId].push(conversionType.id)
      })
    })
    return map
  }, [conversionTypes])
  const conversionTypeNameById = useMemo(() => Object.fromEntries(conversionTypes.map((conversionType) => [conversionType.id, conversionType.name])), [conversionTypes])
  const engagementFilterLabels = useMemo(() => Object.fromEntries((engagementFilterTypes ?? []).map((filter) => [filter.id, filter.name])), [engagementFilterTypes])

  const requestCandidates = useCallback(
    ({ search, page, perPage }: { search: string; page: number; perPage: number }) => fetchCandidates({ search, page, perPage, status: CANDIDATE_STATUS }),
    [fetchCandidates],
  )

  /**
   * The collaborators a walkthrough step picked, kept so the list can show a
   * person who is not on the picker's current page of results.
   */
  const [picked, setPicked] = useState<Collaborator[]>([])
  const rememberCollaborators = useCallback(
    (items: Collaborator[]) => setPicked((current) => [...current, ...items.filter((item) => !current.some((known) => known.id === item.id))]),
    [],
  )
  /** The collaborators with these ids, in this order, from those picked here or on the picker's page. */
  const pickedCollaborators = useCallback(
    (ids: number[]) =>
      ids.flatMap((id) => {
        const known = picked.find((collaborator) => collaborator.id === id) ?? candidates.find((collaborator) => collaborator.id === id)
        return known ? [known] : []
      }),
    [picked, candidates],
  )

  const collaboratorName = useCallback(
    (id: number) => {
      const known =
        candidates.find((collaborator) => collaborator.id === id) ??
        staged.pendingAdditions.find((collaborator) => collaborator.id === id) ??
        picked.find((collaborator) => collaborator.id === id)
      return known ? collaboratorDisplayName(known) : `#${id}`
    },
    [candidates, staged.pendingAdditions, picked],
  )

  /** The names the closed card sentences and Review need, each already in the site's language. */
  const lookups = (i18n: EditorTranslation, runsOn: ProgramSummaryLookups['runsOn']): ProgramSummaryLookups => {
    const { translate } = i18n

    return {
      currencyName: (code) => currencies.find((currency) => currency.code === code)?.name ?? code,
      engagementPhrase: (type) =>
        ENGAGEMENT_PHRASE_SOURCES[type] ? translate(ENGAGEMENT_PHRASE_SOURCES[type]) : (engagementTypes.find((entry) => entry.id === type)?.name ?? type).toLowerCase(),
      programGroupName: (id) => programGroups.find((group) => group.id === id)?.name ?? null,
      collaboratorGroup: (id) => {
        const group = collaboratorGroups.find((entry) => entry.id === id)
        if (!group) return null
        const structure = groupStructures.find((entry) => entry.id === group.structure)
        return {
          name: group.name,
          structureName: structure ? fill(translate('a {structure} group'), { structure: structure.name.toLowerCase() }) : translate('a group'),
          memberCount: group.memberCount ?? 0,
        }
      },
      collaboratorName,
      formatAmount: (amount, units) => formatMoney(amount, units, { definitions: currencies }),
      ruleSentence: (kind, ruleId) =>
        kind === 'engagementFilter'
          ? (engagementFilterLabels[ruleId] ?? ruleId)
          : (postConversionActionTypes.find((option) => option.id === ruleId)?.name ?? ruleId),
      saleRulesOn: (fields) => saleRuleSentencesOn(fields, saleRules.rules, translate),
      resolverTitle: (type) =>
        RESOLVER_TITLE_SOURCES[type] ? translate(RESOLVER_TITLE_SOURCES[type]) : (incentiveResolvers.find((resolver) => resolver.id === type)?.name ?? type),
      runsOn,
    }
  }

  return {
    // Plan and edition
    isWordPress,
    canUseCustomerFilters,
    shipsCustomerFilters,
    showsCustomerFiltersPrompt,
    canLinkCustomers,
    cascadeAllowed,
    hasCollaboratorGroups,
    supportsProgramGroups,
    categoriesSupported: categoryFilterSupport.available,
    // Registries
    currencies,
    currenciesLoading,
    currenciesLoaded,
    fetchCurrencies,
    engagementTypes,
    engagementTypesLoading: loadingStates.engagementTypes,
    engagementCalculationOptions: engagementCalculationOptions as CalculationStrategyOption[],
    incentiveTypes,
    incentiveTypesLoading: loadingStates.incentiveTypes,
    incentiveResolvers,
    incentiveResolversLoading: loadingStates.incentiveResolvers,
    transactionCompilers,
    transactionCompilersLoading: loadingStates.transactionCompilers,
    postConversionActionTypes,
    postConversionActionsLoading: loadingStates.postConversionActionTypes,
    engagementFilterTypes,
    engagementFiltersLoading: loadingStates.engagementFilterTypes,
    engagementFilterLabels,
    saleRules: saleRules.rules,
    saleRulesLoading: saleRules.loading,
    saleRulesFailed: saleRules.failed,
    conversionTypesByIncentive,
    conversionTypeNameById,
    programGroups,
    programGroupsLoading,
    programGroupsFailed,
    // Collaborators
    collaboratorGroups,
    groupStructures,
    boundGroup,
    boundStructure,
    earnerSource,
    staged,
    candidates,
    candidatesLoading,
    candidatePagination: { page: candidatePage, perPage: candidatePerPage, total: candidateTotal, totalPages: candidateTotalPages },
    requestCandidates,
    rememberCollaborators,
    pickedCollaborators,
    collaboratorName,
    lookups,
  }
}

export type ProgramEditorData = ReturnType<typeof useProgramEditorData>
