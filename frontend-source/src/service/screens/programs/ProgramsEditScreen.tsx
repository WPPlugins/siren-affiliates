import { useEffect, useState, useCallback, useRef, useMemo } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { cn } from '@service/components/lib/utils'
import { useProgramsStore } from '@service/stores/programs'
import { useRegistryStore } from '@service/stores/registries'
import { useEngagementCalculationsStore } from '@service/stores/engagement-calculations'
import { CalculationStrategyPicker } from '@service/components/CalculationStrategyPicker'
import { useCollaboratorGroupsStore } from '@service/stores/collaborator-groups'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import type { Collaborator } from '@core/types/collaborator'
import type { ProgramGroup } from '@core/types/program-group'
import type {
  ProgramInput,
  ProgramStatus,
  ProductType,
} from '@core/types/program'
import {
  Button,
  Input,
  Label,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  Checkbox,
  RadioGroup,
  RadioGroupItem,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  LoadingSpinner,
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
} from '@service/components/ui'
import type { ColumnDef } from '@service/components/data-table'
import {
  StagedMembershipManager,
  useStagedMembership,
} from '@service/components/staged-membership'
import { FormField } from '@service/components/form-field'
import { TransactionCompilerList } from '@service/components/commission-calculation'
import {
  validate,
  required,
  getFieldError,
  type ValidationError,
  type ValidationRule,
} from '@service/lib/validation'
import { HelpTooltip, HelpDrawer, ProgramFlowDiagram, type HelpTopic } from '@service/components/help'
import { RegistryActionSelector } from '@service/components/registry-action-selector'
import { CustomerFilterSelector } from '@service/components/customer-filter-selector'
import { useTranslation } from '@service/i18n'

// The backend may return registry values as plain strings OR as {id, name} objects.
// This normalizes either format to a plain string ID.
function resolveRegistryId(value: unknown): string {
  if (typeof value === 'string') return value
  if (value && typeof value === 'object' && 'id' in value) return String((value as { id: unknown }).id)
  return ''
}

// Optional help topic mapping for registry IDs that have help content.
// Unknown types render fine without help icons.
const helpTopicByRegistryId: Record<string, HelpTopic> = {
  // Engagement types
  referredSiteVisit: 'site-visited',
  boundPostUsed: 'blog-post-visited',
  collaboratorProductSold: 'collaborator-product-sold',
  manual: 'manual-attribution',
  collaboratorFormSubmitted: 'collaborator-form-submitted',
  boundCouponUsed: 'coupon-code-used',
  // Incentive types
  saleFixedPerProduct: 'incentive-fixed-per-product',
  saleFixedPerTransaction: 'incentive-fixed-per-transaction',
  saleTransactionPercentage: 'incentive-percentage',
  leadFixed: 'incentive-fixed-per-lead',
  // Incentive resolvers
  newestBindingWins: 'newest-engagement-wins',
  oldestBindingWins: 'oldest-engagement-wins',
  EveryBindingWins: 'every-engagement-wins',
  evenlySharedPool: 'evenly-shared-pool',
  performanceSharedPool: 'performance-shared-pool',
  topScoreWins: 'top-score-wins',
  // Transaction compilers
  includeDiscounts: 'account-for-discounts',
  includeFees: 'account-for-fees',
  includeLineItems: 'commission-on-products',
  includeShipping: 'account-for-shipping',
  includeTaxes: 'account-for-taxes',
}

interface FormData extends Omit<ProgramInput, 'engagementTypes' | 'transactionCompilers'> {
  // Engagement types as a map for easier form handling. Each entry carries
  // the registered calculation strategy id and its args bag. Backend
  // submits as `{ [type]: { calculationType, calculationArgs } }`.
  engagementTypes: Record<
    string,
    { enabled: boolean; calculationType: string; calculationArgs: Record<string, unknown> }
  >
  // Transaction compilers as a map
  transactionCompilers: Record<string, boolean>
  // Line item sub-options
  lineItemCategories: boolean
  lineItemCategoryIds: string
  lineItemSkus: boolean
  lineItemSkuList: string
  lineItemTypes: boolean
  lineItemProductTypes: Record<ProductType, boolean>
  lineItemCollaboratorOwned: boolean
}

const defaultFormData: FormData = {
  name: '',
  description: '',
  status: 'active',
  units: '',
  programGroupId: undefined,
  collaboratorGroupId: null,
  collaboratorIds: [],
  expirationDays: undefined,
  incentiveType: 'saleTransactionPercentage',
  incentiveResolverType: 'newestBindingWins',
  engagementTypes: {},
  transactionCompilers: {},
  incentiveConfig: {
    transactionPercent: undefined,
    payoutPerTransaction: undefined,
    payoutPerProduct: undefined,
    payoutPerLead: undefined,
    autoApprove: false,
    activeConversionTypes: ['sale'],
    leadRequalificationDays: undefined,
  },
  lineItemCategories: false,
  lineItemCategoryIds: '',
  lineItemSkus: false,
  lineItemSkuList: '',
  lineItemTypes: false,
  lineItemProductTypes: { products: true, subscriptions: true },
  lineItemCollaboratorOwned: false,
  postConversionActions: [],
  engagementFilters: [],
}

export function ProgramsEditScreen() {
  const supportsProgramGroups = import.meta.env.FEATURE_PROGRAM_GROUPS as boolean
  const { translate } = useTranslation()
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const isNew = !id

  const {
    current,
    isLoading,
    isSubmitting,
    error,
    fetchOne,
    create,
    update,
    clearCurrent,
    clearError,
  } = useProgramsStore()
  const {
    currencies,
    engagementTypes: registeredEngagementTypes,
    incentiveTypes: registeredIncentiveTypes,
    incentiveResolvers: registeredIncentiveResolvers,
    transactionCompilers: registeredTransactionCompilers,
    conversionTypes: registeredConversionTypes,
    postConversionActionTypes: registeredPostConversionActionTypes,
    engagementFilterTypes: registeredEngagementFilterTypes,
    isLoading: isCurrenciesLoading,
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
  } = useRegistryStore()

  const {
    options: engagementCalculationOptions,
    hasLoaded: engagementCalcsLoaded,
    fetch: fetchEngagementCalculations,
  } = useEngagementCalculationsStore()

  // Build dynamic defaults from registry data
  const defaultEngagementTypes = useMemo(() =>
    Object.fromEntries(
      registeredEngagementTypes.map((t) => [
        t.id,
        { enabled: false, calculationType: 'fixed', calculationArgs: { value: 1 } },
      ])
    ),
    [registeredEngagementTypes]
  )

  // Readable labels for the flowchart's customer-filter step, keyed by filter id.
  const engagementFilterLabels = useMemo(
    () => Object.fromEntries((registeredEngagementFilterTypes ?? []).map((f) => [f.id, f.name])),
    [registeredEngagementFilterTypes]
  )

  const defaultTransactionCompilers = useMemo(() =>
    Object.fromEntries(registeredTransactionCompilers.map(t => [t.id, t.id === 'includeLineItems'])),
    [registeredTransactionCompilers]
  )

  // Build conversion type options by incentive type from registry supportedIncentives
  const conversionTypesByIncentive = useMemo(() => {
    const map: Record<string, string[]> = {}
    registeredConversionTypes.forEach(ct => {
      ct.supportedIncentives?.forEach(incentiveId => {
        if (!map[incentiveId]) map[incentiveId] = []
        map[incentiveId].push(ct.id)
      })
    })
    return map
  }, [registeredConversionTypes])

  const [formData, setFormData] = useState<FormData>(defaultFormData)
  const [validationErrors, setValidationErrors] = useState<ValidationError[]>([])
  const [helpDrawerTopic, setHelpDrawerTopic] = useState<HelpTopic | null>(null)
  const [highlightedSection, setHighlightedSection] = useState<string | null>(null)
  const [activeSection, setActiveSection] = useState<string | null>(null)
  const [showAllGetPaidConfirm, setShowAllGetPaidConfirm] = useState(false)
  const [pendingResolverType, setPendingResolverType] = useState<string | null>(null)
  const [isScrolling, setIsScrolling] = useState(false)
  const [showTaxesConfirm, setShowTaxesConfirm] = useState(false)
  const [pendingTaxesEnabled, setPendingTaxesEnabled] = useState<boolean | null>(null)
  const [programGroups, setProgramGroups] = useState<ProgramGroup[]>([])
  const [isProgramGroupsLoading, setIsProgramGroupsLoading] = useState(false)
  const [registriesLoaded, setRegistriesLoaded] = useState(false)

  const {
    items: collaboratorGroups,
    structures: groupStructures,
    fetchList: fetchCollaboratorGroups,
    fetchStructures: fetchGroupStructures,
  } = useCollaboratorGroupsStore()

  const {
    items: candidateCollaborators,
    total: candidateTotal,
    page: candidatePage,
    perPage: candidatePerPage,
    totalPages: candidateTotalPages,
    isLoading: candidatesLoading,
    fetchList: fetchCandidateCollaborators,
  } = useCollaboratorsStore()

  // Mutually exclusive tabs: a program either binds to a CollaboratorGroup
  // (and inherits its dynamic membership) OR has a direct collaborator list.
  // Some Pro structures gate engagement types on group structure, so the two
  // modes can't coexist — hence the tab UI.
  const [collaboratorMode, setCollaboratorMode] = useState<'group' | 'direct'>('direct')

  const collaboratorStaged = useStagedMembership<Collaborator>({
    getCandidateStagingId: (c) => c.id,
  })

  useEffect(() => {
    // Compile-time fold: tiers without collaborator groups don't register
    // these REST endpoints, so unconditional fetches 404 in the console.
    if (import.meta.env.FEATURE_COLLABORATOR_GROUPS) {
      fetchCollaboratorGroups({ page: 1, perPage: 200 })
      fetchGroupStructures()
    }
    // Seed the collaborator picker so opening the Direct tab feels instant
    // and current-items rows can be labeled by name on load.
    fetchCandidateCollaborators({ page: 1, perPage: 200, status: 'active,inactive,pending' })
  }, [fetchCollaboratorGroups, fetchGroupStructures, fetchCandidateCollaborators])

  // Filter the calc options to those the bound group's structure can
  // support — drops `upline`/`downline` cascade calcs from the picker
  // when the bound group is flat (or no group is bound to a structure
  // that provides layered walker steps). When no group is bound, show
  // every calc (operator can pick freely; binding comes later).
  const calcOptionsForBoundStructure = useMemo(() => {
    const boundGroup = formData.collaboratorGroupId
      ? collaboratorGroups.find((g) => g.id === formData.collaboratorGroupId)
      : null
    const boundStructure = boundGroup
      ? groupStructures.find((s) => s.id === boundGroup.structure)
      : null
    const available = boundStructure?.providedWalkerCapabilities ?? null
    return engagementCalculationOptions.filter((opt) => {
      const required = opt.requiredWalkerCapabilities ?? []
      if (required.length === 0) return true // works against anything
      if (available === null) return true     // no binding yet — don't pre-filter
      return required.every((cap) => available.includes(cap))
    })
  }, [engagementCalculationOptions, collaboratorGroups, groupStructures, formData.collaboratorGroupId])

  // Seed initial mode from the loaded program. A group binding wins when both
  // happen to be present (legacy data); otherwise fall back to direct if there
  // are direct ids, else the default group tab.
  useEffect(() => {
    if (!current) return
    if (current.collaboratorGroupId) {
      setCollaboratorMode('group')
    } else {
      // Default to Direct for any program without a group binding — covers
      // both "explicit direct list" and "nothing picked yet" cases.
      setCollaboratorMode('direct')
    }
  }, [current])

  // Fetch all registries on mount (including currencies for edit mode)
  useEffect(() => {
    if (!registriesLoaded) {
      if (!loadingStates.engagementTypes) fetchEngagementTypes()
      if (!engagementCalcsLoaded) fetchEngagementCalculations()
      if (!loadingStates.incentiveTypes) fetchIncentiveTypes()
      if (!loadingStates.incentiveResolvers) fetchIncentiveResolvers()
      if (!loadingStates.transactionCompilers) fetchTransactionCompilers()
      if (!loadingStates.conversionTypes) fetchConversionTypes()
      if (!loadingStates.postConversionActionTypes) fetchPostConversionActionTypes()
      if (!loadingStates.engagementFilterTypes) fetchEngagementFilterTypes()
      // Also fetch currencies on mount - needed for edit mode to display current value
      if (!currenciesLoaded && !isCurrenciesLoading) fetchCurrencies()
      setRegistriesLoaded(true)
    }
    // Only run once on mount - fetch functions and loading states are intentionally excluded
    // to prevent infinite loops. The registriesLoaded flag ensures this only runs once.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [registriesLoaded])

  // Fetch program groups on mount to determine if selector should be shown
  useEffect(() => {
    if (!supportsProgramGroups) {
      return
    }

    let cancelled = false
    setIsProgramGroupsLoading(true)

    void import('@service/api/program-groups')
      .then(({ programGroupsApi }) => programGroupsApi.list({
        perPage: 100,
        status: 'active,inactive,pending,draft',
      }))
      .then((response) => {
        if (!cancelled) {
          setProgramGroups(response.items)
        }
      })
      .catch(() => {
        if (!cancelled) {
          setProgramGroups([])
        }
      })
      .finally(() => {
        if (!cancelled) {
          setIsProgramGroupsLoading(false)
        }
      })

    return () => {
      cancelled = true
    }
  }, [supportsProgramGroups])

  // Conversion type lookup by ID for display names
  const conversionTypeNameById = useMemo(() =>
    Object.fromEntries(registeredConversionTypes.map(ct => [ct.id, ct.name])),
    [registeredConversionTypes]
  )

  // Refs for intersection observer
  const sectionRefs = useRef<Map<string, HTMLElement>>(new Map())

  // Track which section is in view for scroll-based highlighting
  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => {
        // Don't update during programmatic scrolling
        if (isScrolling) return

        // Find the most visible section
        let maxRatio = 0
        let mostVisibleSection: string | null = null

        entries.forEach((entry) => {
          if (entry.isIntersecting && entry.intersectionRatio > maxRatio) {
            maxRatio = entry.intersectionRatio
            mostVisibleSection = entry.target.id
          }
        })

        if (mostVisibleSection) {
          setActiveSection(mostVisibleSection)
        }
      },
      {
        threshold: [0, 0.25, 0.5, 0.75, 1],
        rootMargin: '-20% 0px -60% 0px', // Focus on items in the top portion of viewport
      }
    )

    // Observe all section elements
    const sections = ['engagement-tracking', 'attribution-model', 'commission-calculation', 'incentive-structure']
    sections.forEach((id) => {
      const element = document.getElementById(id)
      if (element) {
        observer.observe(element)
        sectionRefs.current.set(id, element)
      }
    })

    return () => observer.disconnect()
  }, [isScrolling])

  // Scroll to and highlight a section when clicking on flow diagram steps
  const scrollToSection = useCallback((sectionId: string) => {
    const element = document.getElementById(sectionId)
    if (element) {
      setIsScrolling(true)
      setHighlightedSection(sectionId)
      setActiveSection(sectionId)
      // Use 'start' to ensure the element is in the observer's visible zone
      element.scrollIntoView({ behavior: 'smooth', block: 'start' })
      // Keep scrolling state longer to prevent observer from overriding
      setTimeout(() => {
        setIsScrolling(false)
        setHighlightedSection(null)
      }, 1500)
    }
  }, [])

  // Build validation rules based on current form state
  const getValidationRules = (): ValidationRule<FormData>[] => {
    const rules: ValidationRule<FormData>[] = [
      { field: 'name', validate: required('Program name is required') },
      { field: 'units', validate: required('Currency is required') },
    ]

    // Add incentive-specific validation
    if (formData.incentiveType === 'saleTransactionPercentage') {
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const config = value as FormData['incentiveConfig']
          const percent = config?.transactionPercent
          if (percent === undefined || percent === null) {
            return 'Transaction percent is required'
          }
          if (percent < 0 || percent > 100) {
            return 'Percent must be between 0 and 100'
          }
          return null
        },
      })
    }

    if (formData.incentiveType === 'saleFixedPerTransaction') {
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const config = value as FormData['incentiveConfig']
          const amount = config?.payoutPerTransaction
          if (amount === undefined || amount === null || amount < 0) {
            return 'Payout amount must be 0 or greater'
          }
          return null
        },
      })
    }

    if (formData.incentiveType === 'saleFixedPerProduct') {
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const config = value as FormData['incentiveConfig']
          const amount = config?.payoutPerProduct
          if (amount === undefined || amount === null || amount < 0) {
            return 'Payout amount must be 0 or greater'
          }
          return null
        },
      })
    }

    if (formData.incentiveType === 'leadFixed') {
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const config = value as FormData['incentiveConfig']
          const amount = config?.payoutPerLead
          if (amount === undefined || amount === null || amount < 0) {
            return 'Payout amount must be 0 or greater'
          }
          return null
        },
      })
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const config = value as FormData['incentiveConfig']
          const days = config?.leadRequalificationDays
          if (days !== undefined && days !== null && days < 0) {
            return 'Lead re-qualification window must be 0 or greater'
          }
          return null
        },
      })
    }

    // Expiration days validation
    rules.push({
      field: 'expirationDays',
      validate: (value) => {
        if (value !== undefined && value !== null && (value as number) < 0) {
          return 'Expiration days must be 0 or greater'
        }
        return null
      },
    })

    return rules
  }

  useEffect(() => {
    clearError()
    if (id) {
      fetchOne(parseInt(id))
    } else {
      clearCurrent()
      setFormData(defaultFormData)
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent, clearError])

  // Apply dynamic defaults for new programs when registry data arrives
  useEffect(() => {
    if (isNew && Object.keys(defaultEngagementTypes).length > 0) {
      setFormData(prev => ({
        ...prev,
        engagementTypes: { ...defaultEngagementTypes, ...Object.fromEntries(
          Object.entries(prev.engagementTypes).filter(([, v]) => v.enabled)
        )},
        transactionCompilers: { ...defaultTransactionCompilers, ...Object.fromEntries(
          Object.entries(prev.transactionCompilers).filter(([, v]) => v)
        )},
      }))
    }
  }, [isNew, defaultEngagementTypes, defaultTransactionCompilers])

  useEffect(() => {
    if (current) {
      // Convert current program to form data
      const engagementTypes: FormData['engagementTypes'] = { ...defaultEngagementTypes }
      // API now returns array form:
      //   [{ id, type, calculationType, calculationArgs }]
      // Each row's args is a generic key→value bag (e.g. {value: 100} for `fixed`).
      if (Array.isArray(current.engagementTypes)) {
        current.engagementTypes.forEach((et) => {
          engagementTypes[et.type] = {
            enabled: true,
            calculationType: et.calculationType ?? 'fixed',
            calculationArgs: et.calculationArgs ?? {},
          }
        })
      }

      // For existing programs, use API values if present, otherwise use defaults
      // This handles legacy programs that may have empty transactionCompilers
      const transactionCompilers: FormData['transactionCompilers'] = { ...defaultTransactionCompilers }

      // If API returns compilers, use them (overwriting defaults)
      if (current.transactionCompilers && current.transactionCompilers.length > 0) {
        // Reset to all disabled, then enable only what API returns
        Object.keys(transactionCompilers).forEach((key) => {
          transactionCompilers[key] = false
        })
        // Handle multiple formats from backend:
        // - String format: ['includeLineItems', 'includeDiscounts']
        // - Object with compiler: [{ compiler: 'includeLineItems' }]
        // - Object with id: [{ id: 'includeLineItems' }]
        // - Object with both: [{ id: 1, compiler: 'includeLineItems' }]
        current.transactionCompilers.forEach((tc) => {
          let compilerKey: string | undefined
          if (typeof tc === 'string') {
            compilerKey = tc
          } else if (typeof tc === 'object' && tc !== null) {
            // Try different property names that backend might use
            const obj = tc as Record<string, unknown>
            compilerKey = (obj.compiler as string) || (obj.id as string) || (obj.type as string)
          }
          if (compilerKey && compilerKey in transactionCompilers) {
            transactionCompilers[compilerKey] = true
          }
        })
      }

      // Check if includeLineItems is enabled - if not, all line item filters should be reset
      const hasLineItems = transactionCompilers.includeLineItems

      // Load line item filter values from API, but normalize orphaned states
      // If a parent is disabled, its children should be reset to defaults
      const lineItemCategories = hasLineItems && !!current.lineItemFilters?.inCategories?.length
      const lineItemCategoryIds = lineItemCategories
        ? (current.lineItemFilters?.inCategories?.join(', ') || '')
        : ''
      const lineItemSkus = hasLineItems && !!current.lineItemFilters?.withSkus?.length
      const lineItemSkuList = lineItemSkus
        ? (current.lineItemFilters?.withSkus?.join(', ') || '')
        : ''
      const lineItemTypes = hasLineItems && !!current.lineItemFilters?.withTypes?.length
      // Only load product types from API if lineItemTypes is actually enabled
      const lineItemProductTypes = lineItemTypes
        ? {
            products: current.lineItemFilters?.withTypes?.includes('products') ?? true,
            subscriptions: current.lineItemFilters?.withTypes?.includes('subscriptions') ?? true,
          }
        : { products: true, subscriptions: true }
      const lineItemCollaboratorOwned = hasLineItems && (current.lineItemFilters?.collaboratorOwned ?? false)

      setFormData({
        name: current.name,
        description: current.description,
        status: current.status,
        units: current.units,
        programGroupId: current.programGroupId,
        collaboratorGroupId: current.collaboratorGroupId ?? null,
        collaboratorIds: current.collaboratorIds ?? [],
        expirationDays: current.expirationDays,
        incentiveType: resolveRegistryId(current.incentiveType),
        incentiveResolverType: resolveRegistryId(current.incentiveResolverType),
        engagementTypes,
        transactionCompilers,
        // Merge API incentiveCalculation/incentiveConfig with defaults to ensure all fields exist
        // Filter out null/undefined/empty values from API response so they don't overwrite defaults
        incentiveConfig: {
          ...defaultFormData.incentiveConfig,
          ...Object.fromEntries(
            Object.entries(current.incentiveCalculation || current.incentiveConfig || {})
              .filter(([key, v]) => {
                // Filter out null/undefined
                if (v === null || v === undefined) return false
                // For activeConversionTypes, also filter out empty arrays
                if (key === 'activeConversionTypes' && Array.isArray(v) && v.length === 0) return false
                return true
              })
          ),
        },
        lineItemCategories,
        lineItemCategoryIds,
        lineItemSkus,
        lineItemSkuList,
        lineItemTypes,
        lineItemProductTypes,
        lineItemCollaboratorOwned,
        postConversionActions: current.postConversionActions ?? [],
        engagementFilters: current.engagementFilters ?? [],
      })
    }
  }, [current, defaultEngagementTypes, defaultTransactionCompilers])

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()

    // Run validation
    const result = validate(formData, getValidationRules())
    setValidationErrors(result.errors)

    if (!result.valid) {
      return
    }

    // Convert form data back to ProgramInput. Backend expects:
    //   { [type]: { calculationType, calculationArgs: {value: N, ...} } }
    // Only include engagement types that are registered on the backend.
    const availableIds = new Set(registeredEngagementTypes.map((t) => t.id))
    const engagementTypes: Record<string, { calculationType: string; calculationArgs: Record<string, unknown> }> = {}
    Object.entries(formData.engagementTypes)
      .filter(([type, config]) => config.enabled && availableIds.has(type))
      .forEach(([type, config]) => {
        engagementTypes[type] = {
          calculationType: config.calculationType,
          calculationArgs: config.calculationArgs,
        }
      })

    const transactionCompilers: string[] = Object.entries(formData.transactionCompilers)
      .filter(([, enabled]) => enabled)
      .map(([type]) => type)

    // Mutually exclusive membership write. The active tab is the source of
    // truth — the inactive side is explicitly cleared so the backend listeners
    // converge on a single mode.
    const finalCollaboratorIds =
      collaboratorMode === 'direct'
        ? [
            ...(formData.collaboratorIds ?? []).filter(
              (cid) => !collaboratorStaged.pendingRemovalIds.has(cid)
            ),
            ...collaboratorStaged.pendingAdditions.map((c) => c.id),
          ]
        : []
    const finalCollaboratorGroupId =
      collaboratorMode === 'group' ? formData.collaboratorGroupId ?? null : null

    const input: ProgramInput = {
      name: formData.name,
      description: formData.description,
      status: formData.status,
      units: formData.units,
      programGroupId: formData.programGroupId,
      collaboratorGroupId: finalCollaboratorGroupId,
      collaboratorIds: finalCollaboratorIds,
      expirationDays: formData.expirationDays,
      incentiveType: formData.incentiveType,
      incentiveResolverType: formData.incentiveResolverType,
      engagementTypes,
      transactionCompilers,
      incentiveConfig: formData.incentiveConfig,
      lineItemFilters: formData.transactionCompilers.includeLineItems
        ? {
            inCategories:
              formData.lineItemCategories && formData.lineItemCategoryIds
                ? formData.lineItemCategoryIds
                    .split(',')
                    .map((s) => s.trim())
                    .filter((s) => s)
                : undefined,
            withSkus:
              formData.lineItemSkus && formData.lineItemSkuList
                ? formData.lineItemSkuList
                    .split(',')
                    .map((s) => s.trim())
                    .filter((s) => s)
                : undefined,
            withTypes: formData.lineItemTypes
              ? Object.entries(formData.lineItemProductTypes)
                  .filter(([, enabled]) => enabled)
                  .map(([type]) => type as ProductType)
              : undefined,
            collaboratorOwned: formData.lineItemCollaboratorOwned,
          }
        : undefined,
      postConversionActions: formData.postConversionActions ?? [],
      engagementFilters: formData.engagementFilters ?? [],
    }

    try {
      if (isNew) {
        await create(input)
      } else {
        await update(parseInt(id!), input)
      }
      navigate('/programs')
    } catch {
      // Error is handled by the store
    }
  }

  const updateField = <K extends keyof FormData>(key: K, value: FormData[K]) => {
    setFormData((prev) => ({ ...prev, [key]: value }))
  }

  const updateEngagementType = (
    type: string,
    field: 'enabled' | 'calculationType' | 'calculationArgs',
    value: boolean | string | Record<string, unknown>
  ) => {
    setFormData((prev) => ({
      ...prev,
      engagementTypes: {
        ...prev.engagementTypes,
        [type]: { ...prev.engagementTypes[type], [field]: value },
      },
    }))
  }

  const updateEngagementTypeArg = (type: string, argKey: string, argValue: unknown) => {
    setFormData((prev) => ({
      ...prev,
      engagementTypes: {
        ...prev.engagementTypes,
        [type]: {
          ...prev.engagementTypes[type],
          calculationArgs: {
            ...prev.engagementTypes[type].calculationArgs,
            [argKey]: argValue,
          },
        },
      },
    }))
  }

  const updateTransactionCompiler = (type: string, enabled: boolean) => {
    setFormData((prev) => {
      const newData: FormData = {
        ...prev,
        transactionCompilers: { ...prev.transactionCompilers, [type]: enabled },
      }

      // When includeLineItems is toggled OFF, reset all line item filter children
      if (type === 'includeLineItems' && !enabled) {
        newData.lineItemCategories = false
        newData.lineItemCategoryIds = ''
        newData.lineItemSkus = false
        newData.lineItemSkuList = ''
        newData.lineItemTypes = false
        newData.lineItemProductTypes = { products: true, subscriptions: true }
        newData.lineItemCollaboratorOwned = false
      }

      return newData
    })
  }

  /**
   * Updates a line item filter boolean field.
   * When a parent filter is toggled OFF, its children are reset to defaults.
   */
  const updateLineItemFilter = <K extends 'lineItemCategories' | 'lineItemSkus' | 'lineItemTypes' | 'lineItemCollaboratorOwned'>(
    key: K,
    value: boolean
  ) => {
    setFormData((prev) => {
      const newData: FormData = { ...prev, [key]: value }

      // Reset children when parent is toggled off
      if (!value) {
        switch (key) {
          case 'lineItemCategories':
            newData.lineItemCategoryIds = ''
            break
          case 'lineItemSkus':
            newData.lineItemSkuList = ''
            break
          case 'lineItemTypes':
            newData.lineItemProductTypes = { products: true, subscriptions: true }
            break
        }
      }

      return newData
    })
  }

  const updateIncentiveConfig = <K extends keyof NonNullable<FormData['incentiveConfig']>>(
    key: K,
    value: NonNullable<FormData['incentiveConfig']>[K]
  ) => {
    setFormData((prev) => ({
      ...prev,
      incentiveConfig: { ...prev.incentiveConfig, [key]: value },
    }))
  }

  const toggleConversionType = (type: string) => {
    // Ensure activeConversionTypes is always an array
    const rawTypes = formData.incentiveConfig?.activeConversionTypes
    const current = Array.isArray(rawTypes) ? rawTypes : []
    const newTypes = current.includes(type)
      ? current.filter((t) => t !== type)
      : [...current, type]
    updateIncentiveConfig('activeConversionTypes', newTypes)
  }

  const featureSupport = current?.featureSupport
  // TODO: API should provide featureSupport on Program (recurringCommissions, leads) for conditional fields.
  const supportsRecurring = featureSupport?.recurringCommissions !== false
  const supportsLeads = featureSupport?.leads !== false

  // Check if at least one engagement type is enabled
  // Note: Don't filter by available types here - that causes button to be disabled
  // while registries are loading. Backend will validate the actual types.
  const hasEngagements = Object.values(formData.engagementTypes).some((config) => config.enabled)
  const activeConversionTypesArray = Array.isArray(formData.incentiveConfig?.activeConversionTypes)
    ? formData.incentiveConfig.activeConversionTypes
    : []
  const hasCreditedConversions = activeConversionTypesArray.length > 0
  const hasCompilers = Object.values(formData.transactionCompilers).some((enabled) => enabled)
  const invalidCategoryFilter = formData.lineItemCategories && !formData.lineItemCategoryIds.trim()
  const invalidSkuFilter = formData.lineItemSkus && !formData.lineItemSkuList.trim()
  const invalidTypeFilter = formData.lineItemTypes
    && !Object.values(formData.lineItemProductTypes).some((enabled) => enabled)
  const hasInvalidLineItemFilters = invalidCategoryFilter || invalidSkuFilter || invalidTypeFilter
  const commissionConfigValid = (() => {
    switch (formData.incentiveType) {
      case 'saleTransactionPercentage': {
        const percent = formData.incentiveConfig?.transactionPercent
        return percent !== undefined && percent !== null && percent >= 0 && percent <= 100
      }
      case 'saleFixedPerTransaction': {
        const amount = formData.incentiveConfig?.payoutPerTransaction
        return amount !== undefined && amount !== null && amount >= 0
      }
      case 'saleFixedPerProduct': {
        const amount = formData.incentiveConfig?.payoutPerProduct
        return amount !== undefined && amount !== null && amount >= 0
      }
      case 'leadFixed': {
        const amount = formData.incentiveConfig?.payoutPerLead
        return amount !== undefined && amount !== null && amount >= 0
      }
      default:
        return true
    }
  })()

  // Get dynamic currency symbol from registry based on selected units
  const currencySymbol = useMemo(() => {
    if (!formData.units) return '$'
    const currency = currencies.find((c) => c.code === formData.units)
    return currency?.symbol || currency?.code || '$'
  }, [formData.units, currencies])

  const isSaveDisabled =
    isSubmitting ||
    !formData.name.trim() ||
    !formData.units ||
    !hasEngagements ||
    !hasCreditedConversions ||
    !hasCompilers ||
    hasInvalidLineItemFilters ||
    !commissionConfigValid ||
    // Group tab requires an actual selection — there's no "no group" option,
    // since "no group" is what the Direct tab is for.
    (collaboratorMode === 'group' && !formData.collaboratorGroupId)

  const getConversionTypeOptions = (incentiveTypeId: string) => {
    let options = conversionTypesByIncentive[incentiveTypeId] || []
    // Filter by feature support
    if (!supportsRecurring) {
      options = options.filter((type) => type !== 'renewal')
    }
    if (!supportsLeads) {
      options = options.filter((type) => type !== 'lead')
    }
    return options
  }

  const renderConversionTypeOptions = (incentiveTypeId: string) => {
    const availableTypes = getConversionTypeOptions(incentiveTypeId)
    if (availableTypes.length === 0) {
      return (
        <div className="space-y-2">
          <Label>Credit Conversions For...</Label>
          <p className="text-sm text-muted-foreground">No conversion types available.</p>
        </div>
      )
    }

    const activeTypes = formData.incentiveConfig?.activeConversionTypes
    const activeTypesArray = Array.isArray(activeTypes) ? activeTypes : []

    return (
    <div className="space-y-2">
      <Label>Credit Conversions For...</Label>
      <div className="space-y-2">
        {availableTypes.map((type) => (
          <div key={type} className="flex items-center space-x-2">
            <Checkbox
              id={`conversion-${type}`}
              checked={activeTypesArray.includes(type)}
              onCheckedChange={() => toggleConversionType(type)}
            />
            <Label htmlFor={`conversion-${type}`} className="font-normal">
              {conversionTypeNameById[type] || type}
            </Label>
          </div>
        ))}
      </div>
    </div>
    )
  }

  const handleCurrencyOpen = (open: boolean) => {
    if (!open || currenciesLoaded || isCurrenciesLoading) return
    fetchCurrencies()
  }

  const handleTaxesToggle = (checked: boolean) => {
    if (checked && !formData.transactionCompilers.includeTaxes) {
      setPendingTaxesEnabled(true)
      setShowTaxesConfirm(true)
      return
    }
    updateTransactionCompiler('includeTaxes', checked)
  }

  const renderLineItemOptions = () => (
    <>
      <div className="space-y-2">
        <div className="flex items-center space-x-2">
          <Checkbox
            id="lineItemCategories"
            checked={formData.lineItemCategories}
            onCheckedChange={(checked) => updateLineItemFilter('lineItemCategories', checked === true)}
          />
          <Label htmlFor="lineItemCategories" className="font-normal flex items-center">
            In all of these Categories
            <HelpTooltip topic="filter-by-category" side="right" onLearnMore={setHelpDrawerTopic} />
          </Label>
        </div>
        {formData.lineItemCategories && (
          <div className="ml-6 pl-4 border-l">
            <Input
              placeholder={translate('Enter category slugs (comma-separated)')}
              value={formData.lineItemCategoryIds || ''}
              onChange={(e) => updateField('lineItemCategoryIds', e.target.value)}
            />
          </div>
        )}
      </div>

      <div className="space-y-2">
        <div className="flex items-center space-x-2">
          <Checkbox
            id="lineItemSkus"
            checked={formData.lineItemSkus}
            onCheckedChange={(checked) => updateLineItemFilter('lineItemSkus', checked === true)}
          />
          <Label htmlFor="lineItemSkus" className="font-normal flex items-center">
            With Any of these SKUs
            <HelpTooltip topic="filter-by-sku" side="right" onLearnMore={setHelpDrawerTopic} />
          </Label>
        </div>
        {formData.lineItemSkus && (
          <div className="ml-6 pl-4 border-l">
            <Input
              placeholder={translate('Enter SKUs (comma-separated)')}
              value={formData.lineItemSkuList || ''}
              onChange={(e) => updateField('lineItemSkuList', e.target.value)}
            />
          </div>
        )}
      </div>

      <div className="space-y-2">
        <div className="flex items-center space-x-2">
          <Checkbox
            id="lineItemTypes"
            checked={formData.lineItemTypes}
            onCheckedChange={(checked) => updateLineItemFilter('lineItemTypes', checked === true)}
          />
          <Label htmlFor="lineItemTypes" className="font-normal flex items-center">
            With Any of these Types
            <HelpTooltip topic="filter-by-type" side="right" onLearnMore={setHelpDrawerTopic} />
          </Label>
        </div>

        {formData.lineItemTypes && (
          <div className="ml-6 pl-4 border-l space-y-2">
            <div className="flex items-center space-x-2">
              <Checkbox
                id="typeProducts"
                checked={formData.lineItemProductTypes.products}
                onCheckedChange={(checked) =>
                  setFormData((prev) => ({
                    ...prev,
                    lineItemProductTypes: {
                      ...prev.lineItemProductTypes,
                      products: checked === true,
                    },
                  }))
                }
              />
              <Label htmlFor="typeProducts" className="font-normal">
                Products
              </Label>
            </div>
            <div className="flex items-center space-x-2">
              <Checkbox
                id="typeSubscriptions"
                checked={formData.lineItemProductTypes.subscriptions}
                onCheckedChange={(checked) =>
                  setFormData((prev) => ({
                    ...prev,
                    lineItemProductTypes: {
                      ...prev.lineItemProductTypes,
                      subscriptions: checked === true,
                    },
                  }))
                }
              />
              <Label htmlFor="typeSubscriptions" className="font-normal">
                Subscriptions
              </Label>
            </div>
          </div>
        )}
      </div>

      <div className="flex items-center space-x-2">
        <Checkbox
          id="lineItemCollaboratorOwned"
          checked={formData.lineItemCollaboratorOwned}
          onCheckedChange={(checked) => updateField('lineItemCollaboratorOwned', checked === true)}
        />
        <Label htmlFor="lineItemCollaboratorOwned" className="font-normal flex items-center">
          Collaborator Owned Products Only
          <HelpTooltip topic="filter-collaborator-owned" side="right" onLearnMore={setHelpDrawerTopic} />
        </Label>
      </div>
    </>
  )

  if (isLoading && !isNew) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  return (
    <div>
      <h1 className="text-2xl font-semibold mb-6">{isNew ? translate('New Program') : translate('Edit Program')}</h1>

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">{error}</div>
      )}

      <div className="flex gap-8 items-start relative">
        {/* Main form column */}
        <form onSubmit={handleSubmit} className="flex-1 max-w-2xl space-y-6 min-h-0 pb-[50vh]">
        {/* Basic Information */}
        <div className="space-y-4">
          <FormField
            label={translate('Name')}
            htmlFor="name"
            required
            error={getFieldError(validationErrors, 'name')}
          >
            <Input
              id="name"
              value={formData.name}
              onChange={(e) => updateField('name', e.target.value)}
              placeholder={translate('e.g., Affiliate Program - Lead Gen')}
            />
          </FormField>

          <FormField label={translate('Description')} htmlFor="description">
            <Input
              id="description"
              value={formData.description}
              onChange={(e) => updateField('description', e.target.value)}
              placeholder={translate('Describe what this program offers')}
            />
          </FormField>

          <div className="grid grid-cols-2 gap-4">
            <div className="space-y-2">
              <Label htmlFor="status">{translate('Status')}</Label>
              <Select
                value={formData.status}
                onValueChange={(value: ProgramStatus) => updateField('status', value)}
              >
                <SelectTrigger id="status">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="draft">{translate('Draft')}</SelectItem>
                  <SelectItem value="active">{translate('Active')}</SelectItem>
                  <SelectItem value="inactive">{translate('Inactive')}</SelectItem>
                </SelectContent>
              </Select>
            </div>

            <FormField
              label="Currency"
              htmlFor="units"
              required
              error={getFieldError(validationErrors, 'units')}
            >
              <Select
                value={formData.units}
                onValueChange={(value) => updateField('units', value)}
                onOpenChange={handleCurrencyOpen}
              >
                <SelectTrigger id="units">
                  <SelectValue placeholder={translate('Select currency')} />
                </SelectTrigger>
                <SelectContent>
                  {isCurrenciesLoading ? (
                    <div className="px-3 py-2 text-sm text-muted-foreground">Loading currencies...</div>
                  ) : currencies.length > 0 ? (
                    currencies.map((currency) => (
                      <SelectItem key={currency.code} value={currency.code}>
                        {currency.code} - {currency.label}
                      </SelectItem>
                    ))
                  ) : (
                    <div className="px-3 py-2 text-sm text-muted-foreground">No currencies available</div>
                  )}
                </SelectContent>
              </Select>
            </FormField>
          </div>

          {supportsProgramGroups && (programGroups.length > 0 || isProgramGroupsLoading) && (
            <div className="space-y-2">
              <Label htmlFor="programGroup">
                Program Group (Optional)
                <HelpTooltip topic="program-groups" onLearnMore={setHelpDrawerTopic} />
              </Label>
              <Select
                value={formData.programGroupId?.toString() || 'none'}
                onValueChange={(value) =>
                  updateField('programGroupId', value === 'none' ? undefined : parseInt(value))
                }
              >
                <SelectTrigger id="programGroup">
                  <SelectValue placeholder={translate('No group')} />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="none">No group</SelectItem>
                  {isProgramGroupsLoading ? (
                    <div className="px-3 py-2 text-sm text-muted-foreground">Loading program groups...</div>
                  ) : (
                    programGroups.map((group) => (
                      <SelectItem key={group.id} value={group.id.toString()}>
                        {group.name}
                      </SelectItem>
                    ))
                  )}
                </SelectContent>
              </Select>
            </div>
          )}

          <FormField
            label={
              <span>
                Engagement Expiration (Days)
                <HelpTooltip topic="expiration-days" onLearnMore={setHelpDrawerTopic} />
              </span>
            }
            htmlFor="expirationDays"
            description="How long an engagement remains valid. Leave empty for no expiration."
            error={getFieldError(validationErrors, 'expirationDays')}
          >
            <Input
              id="expirationDays"
              type="number"
              min="0"
              value={formData.expirationDays ?? ''}
              onChange={(e) =>
                updateField('expirationDays', e.target.value ? parseInt(e.target.value) : undefined)
              }
              placeholder={translate('e.g., 60')}
            />
          </FormField>
        </div>

        {/* Who can earn from this program?
            Mutually exclusive: bind to a CollaboratorGroup (dynamic membership)
            OR pick collaborators directly. Switching tabs and saving clears
            the other side's binding, since group structure can change which
            engagement types are valid. */}
        <Card>
          <CardHeader>
            <CardTitle className="inline-flex items-center">
              {translate('Who can earn from this program?')}
              <HelpTooltip topic="what-is-collaborator-group" onLearnMore={setHelpDrawerTopic} />
            </CardTitle>
            <CardDescription>
              {translate(
                'Bind a Collaborator Group to inherit its membership, or pick collaborators directly. Only one mode at a time.'
              )}
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Tabs
              value={collaboratorMode}
              onValueChange={(v) => setCollaboratorMode(v as 'group' | 'direct')}
            >
              <TabsList className="mb-4 grid w-full grid-cols-2">
                <TabsTrigger value="direct">{translate('Pick Collaborators Directly')}</TabsTrigger>
                <TabsTrigger value="group">{translate('Use a Collaborator Group')}</TabsTrigger>
              </TabsList>
              <TabsContent value="group" className="space-y-2">
                <Label htmlFor="collaboratorGroup">
                  {translate('Collaborator Group')}
                </Label>
                {collaboratorGroups.length === 0 ? (
                  <p className="text-sm text-muted-foreground">
                    {translate('No collaborator groups yet. Create one to bind it here.')}
                  </p>
                ) : (
                  <Select
                    value={formData.collaboratorGroupId?.toString() ?? ''}
                    onValueChange={(value) =>
                      updateField('collaboratorGroupId', parseInt(value))
                    }
                  >
                    <SelectTrigger id="collaboratorGroup">
                      <SelectValue placeholder={translate('Select a group...')} />
                    </SelectTrigger>
                    <SelectContent>
                      {collaboratorGroups.map((group) => (
                        <SelectItem key={group.id} value={group.id.toString()}>
                          {group.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                )}
              </TabsContent>
              <TabsContent value="direct">
                <StagedMembershipManager<Collaborator, Collaborator>
                  title={translate('Collaborators')}
                  currentItems={candidateCollaborators.filter((c) =>
                    (formData.collaboratorIds ?? []).includes(c.id)
                  )}
                  currentColumns={
                    [
                      { id: 'fullName', header: translate('Name'), cell: (c) => c.fullName },
                      { id: 'email', header: translate('Email'), cell: (c) => c.email },
                      { id: 'status', header: translate('Status'), cell: (c) => c.status },
                    ] satisfies ColumnDef<Collaborator>[]
                  }
                  emptyCurrentMessage={translate('No collaborators picked. Click Add to stage some.')}
                  getCurrentStagingId={(c) => c.id}
                  staged={collaboratorStaged}
                  pendingAdditionColumns={
                    [
                      { id: 'fullName', header: translate('Name'), cell: (c) => c.fullName },
                      { id: 'email', header: translate('Email'), cell: (c) => c.email },
                      { id: 'status', header: translate('Status'), cell: (c) => c.status },
                    ] satisfies ColumnDef<Collaborator>[]
                  }
                  getCandidateStagingId={(c) => c.id}
                  pickerTitle={translate('Add Collaborators to Program')}
                  pickerDescription={translate(
                    'Search and select collaborators. Selections are staged; click Update to save.'
                  )}
                  pickerCandidates={candidateCollaborators}
                  pickerColumns={
                    [
                      { id: 'fullName', header: translate('Name'), cell: (c) => c.fullName },
                      { id: 'email', header: translate('Email'), cell: (c) => c.email },
                      { id: 'status', header: translate('Status'), cell: (c) => c.status },
                    ] satisfies ColumnDef<Collaborator>[]
                  }
                  pickerIsLoading={candidatesLoading}
                  pickerPagination={{
                    page: candidatePage,
                    perPage: candidatePerPage,
                    total: candidateTotal,
                    totalPages: candidateTotalPages,
                  }}
                  onPickerParamsChange={({ search, page, perPage }) =>
                    fetchCandidateCollaborators({
                      search,
                      page,
                      perPage,
                      status: 'active,inactive,pending',
                    })
                  }
                  onOpenPicker={() =>
                    fetchCandidateCollaborators({
                      page: 1,
                      perPage: 10,
                      status: 'active,inactive,pending',
                    })
                  }
                  addButtonLabel={translate('Add Collaborators')}
                />
              </TabsContent>
            </Tabs>
          </CardContent>
        </Card>

        {/* Customer Filters — registry-driven vetoes applied before an engagement is created.
            Rendered only when filters are registered (tier-gated, like post-conversion actions),
            and placed above engagement tracking to match the flowchart order (filters gate the
            customer before the engagement step). */}
        {(registeredEngagementFilterTypes ?? []).length > 0 && (
          <Card
            id="customer-filters"
            className={cn(
              'transition-all duration-300',
              highlightedSection === 'customer-filters' && 'animate-glow ring-2 ring-primary',
              activeSection === 'customer-filters' && 'ring-2 ring-primary/40'
            )}
          >
            <CardHeader>
              <CardTitle>{translate('Customer Filters')}</CardTitle>
              <CardDescription>
                {translate('Optionally limit which customers create engagements for this program. Hover a filter for details.')}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <CustomerFilterSelector
                options={registeredEngagementFilterTypes}
                selected={formData.engagementFilters ?? []}
                onChange={(next) => updateField('engagementFilters', next)}
                loading={loadingStates.engagementFilterTypes}
                idPrefix="engagement-filter"
              />
            </CardContent>
          </Card>
        )}

        {/* Engagement Tracking Events - FIRST to match flowchart order */}
        <Card
          id="engagement-tracking"
          className={cn(
            'transition-all duration-300',
            highlightedSection === 'engagement-tracking' && 'animate-glow ring-2 ring-primary',
            activeSection === 'engagement-tracking' && 'ring-2 ring-primary/40'
          )}
        >
          <CardHeader>
            <CardTitle>
              Engagement Tracking Events
              <HelpTooltip topic="what-is-engagement" onLearnMore={setHelpDrawerTopic} />
            </CardTitle>
            <CardDescription>
              Select which customer interactions create engagements for attribution
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            {loadingStates.engagementTypes ? (
              <div className="text-sm text-muted-foreground">Loading engagement types...</div>
            ) : registeredEngagementTypes.length === 0 ? (
              <div className="text-sm text-muted-foreground">
                No engagement types available. Please check your backend configuration.
              </div>
            ) : (
              registeredEngagementTypes.map((regType) => (
                <div key={regType.id} className="space-y-2">
                  <div className="flex items-start space-x-2">
                    <Checkbox
                      id={`engagement-${regType.id}`}
                      checked={formData.engagementTypes[regType.id]?.enabled ?? false}
                      onCheckedChange={(checked) =>
                        updateEngagementType(regType.id, 'enabled', checked === true)
                      }
                    />
                    <div className="grid gap-1.5 leading-none">
                      <Label htmlFor={`engagement-${regType.id}`} className="font-normal flex items-center">
                        {regType.name}
                        {helpTopicByRegistryId[regType.id] && (
                          <HelpTooltip
                            topic={helpTopicByRegistryId[regType.id]}
                            side="right"
                            onLearnMore={setHelpDrawerTopic}
                          />
                        )}
                      </Label>
                      {regType.description && (
                        <p className="text-sm text-muted-foreground">{regType.description}</p>
                      )}
                    </div>
                  </div>
                  {formData.engagementTypes[regType.id]?.enabled && (
                    <div className="ml-6 pl-4 border-l space-y-2">
                      <CalculationStrategyPicker
                        options={calcOptionsForBoundStructure}
                        value={formData.engagementTypes[regType.id]?.calculationType ?? 'fixed'}
                        args={formData.engagementTypes[regType.id]?.calculationArgs ?? {}}
                        onChangeStrategy={(id) =>
                          updateEngagementType(regType.id, 'calculationType', id)
                        }
                        onChangeArg={(key, value) =>
                          updateEngagementTypeArg(regType.id, key, value)
                        }
                        idPrefix={`engagement-calc-${regType.id}`}
                        label="Calculation"
                        helpTopic="engagement-calculation"
                        helpTopicByArg={{
                          value: 'engagement-points',
                          pointsAtLayer1: 'engagement-cascade-layer',
                          pointsAtLayer2: 'engagement-cascade-layer',
                          pointsAtLayer3: 'engagement-cascade-layer',
                          pointsAtLayer4: 'engagement-cascade-layer',
                          pointsAtLayer5: 'engagement-cascade-layer',
                        }}
                        onHelpLearnMore={setHelpDrawerTopic}
                      />
                    </div>
                  )}
                </div>
              ))
            )}
          </CardContent>
        </Card>

        {/* Attribution Model - 2nd in flow */}
        <Card
          id="attribution-model"
          className={cn(
            'transition-all duration-300',
            highlightedSection === 'attribution-model' && 'animate-glow ring-2 ring-primary',
            activeSection === 'attribution-model' && 'ring-2 ring-primary/40'
          )}
        >
          <CardHeader>
            <CardTitle>
              Attribution Model
              <HelpTooltip topic="attribution-model" onLearnMore={setHelpDrawerTopic} />
            </CardTitle>
            <CardDescription>
              How credit is assigned when multiple collaborators engage a customer before conversion
            </CardDescription>
          </CardHeader>
          <CardContent>
            {loadingStates.incentiveResolvers ? (
              <div className="text-sm text-muted-foreground">Loading attribution models...</div>
            ) : registeredIncentiveResolvers.length === 0 ? (
              <div className="text-sm text-muted-foreground">
                No attribution models available. Please check your backend configuration.
              </div>
            ) : (
              <RadioGroup
                value={formData.incentiveResolverType}
                onValueChange={(value: string) => {
                  // Show confirmation for "All Get Paid" since it multiplies costs
                  if (value === 'EveryBindingWins' && formData.incentiveResolverType !== 'EveryBindingWins') {
                    setPendingResolverType(value)
                    setShowAllGetPaidConfirm(true)
                  } else {
                    updateField('incentiveResolverType', value)
                  }
                }}
              >
                {registeredIncentiveResolvers.map((regType) => (
                <div key={regType.id} className="flex items-start space-x-2 py-1">
                  <RadioGroupItem value={regType.id} id={`resolver-${regType.id}`} className="mt-0.5" />
                  <div className="grid gap-0.5 leading-none">
                    <Label htmlFor={`resolver-${regType.id}`} className="font-normal flex items-center">
                      {regType.name}
                      {helpTopicByRegistryId[regType.id] && (
                        <HelpTooltip
                          topic={helpTopicByRegistryId[regType.id]}
                          side="right"
                          onLearnMore={setHelpDrawerTopic}
                        />
                      )}
                    </Label>
                    {regType.description && (
                      <p className="text-sm text-muted-foreground">{regType.description}</p>
                    )}
                  </div>
                </div>
                ))}
              </RadioGroup>
            )}
          </CardContent>
        </Card>

        {/* Commission Calculation - 3rd in flow */}
        <Card
          id="commission-calculation"
          className={cn(
            'transition-all duration-300',
            highlightedSection === 'commission-calculation' && 'animate-glow ring-2 ring-primary',
            activeSection === 'commission-calculation' && 'ring-2 ring-primary/40'
          )}
        >
          <CardHeader>
            <CardTitle>
              Commission Calculation
              <HelpTooltip topic="commission-calculation" onLearnMore={setHelpDrawerTopic} />
            </CardTitle>
            <CardDescription>
              Select which parts of the transaction are included when calculating commissions
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            {loadingStates.transactionCompilers ? (
              <div className="text-sm text-muted-foreground">Loading transaction compilers...</div>
            ) : (
              <TransactionCompilerList
                options={registeredTransactionCompilers.map((tc) => ({
                  id: tc.id,
                  label: tc.name,
                  description: tc.description,
                  helpTopic: helpTopicByRegistryId[tc.id],
                }))}
                enabled={formData.transactionCompilers}
                onToggle={(type, enabled) =>
                  type === 'includeTaxes'
                    ? handleTaxesToggle(enabled)
                    : updateTransactionCompiler(type, enabled)
                }
                renderLineItemOptions={renderLineItemOptions}
                onLearnMore={setHelpDrawerTopic}
              />
            )}
          </CardContent>
        </Card>

        {/* Incentive Structure - 4th in flow */}
        <Card
          id="incentive-structure"
          className={cn(
            'transition-all duration-300',
            highlightedSection === 'incentive-structure' && 'animate-glow ring-2 ring-primary',
            activeSection === 'incentive-structure' && 'ring-2 ring-primary/40'
          )}
        >
          <CardHeader>
            <CardTitle>
              Incentive Structure
              <HelpTooltip topic="incentive-structure" onLearnMore={setHelpDrawerTopic} />
            </CardTitle>
            <CardDescription>Define how rewards are calculated for conversions</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            {loadingStates.incentiveTypes ? (
              <div className="text-sm text-muted-foreground">Loading incentive types...</div>
            ) : registeredIncentiveTypes.length === 0 ? (
              <div className="text-sm text-muted-foreground">
                No incentive types available. Please check your backend configuration.
              </div>
            ) : (
              <RadioGroup
                value={formData.incentiveType}
                onValueChange={(value: string) => updateField('incentiveType', value)}
              >
                {registeredIncentiveTypes.map((regType) => (
                  <div key={regType.id} className="space-y-2">
                    <div className="flex items-start space-x-2">
                      <RadioGroupItem value={regType.id} id={`incentive-${regType.id}`} className="mt-0.5" />
                      <div className="grid gap-0.5 leading-none">
                        <Label htmlFor={`incentive-${regType.id}`} className="font-normal flex items-center">
                          {regType.name}
                          {helpTopicByRegistryId[regType.id] && (
                            <HelpTooltip
                              topic={helpTopicByRegistryId[regType.id]}
                              side="right"
                              onLearnMore={setHelpDrawerTopic}
                            />
                          )}
                        </Label>
                        {regType.description && (
                          <p className="text-sm text-muted-foreground">{regType.description}</p>
                        )}
                      </div>
                    </div>

                    {/* Conditional fields for selected incentive type */}
                    {formData.incentiveType === regType.id && (
                    <div className="ml-6 pl-4 border-l space-y-4">
                      {regType.id === 'saleTransactionPercentage' && (
                        <>
                          <FormField
                            label="Percent"
                            htmlFor="transactionPercent"
                            required
                            error={getFieldError(validationErrors, 'incentiveConfig')}
                          >
                            <Input
                              id="transactionPercent"
                              type="number"
                              min="0"
                              max="100"
                              step="0.01"
                              value={formData.incentiveConfig?.transactionPercent ?? ''}
                              onChange={(e) =>
                                updateIncentiveConfig(
                                  'transactionPercent',
                                  parseFloat(e.target.value) || 0
                                )
                              }
                            />
                          </FormField>
                          {renderConversionTypeOptions(regType.id)}
                          <div className="flex items-center space-x-2">
                            <Checkbox
                              id="auto-approve"
                              checked={formData.incentiveConfig?.autoApprove}
                              onCheckedChange={(checked) =>
                                updateIncentiveConfig('autoApprove', checked === true)
                              }
                            />
                            <Label htmlFor="auto-approve" className="font-normal">
                              Auto Approve Completed Transactions
                            </Label>
                          </div>
                        </>
                      )}

                      {regType.id === 'saleFixedPerTransaction' && (
                        <>
                          <FormField
                            label="Payout Amount"
                            htmlFor="payoutPerTransaction"
                            required
                            error={getFieldError(validationErrors, 'incentiveConfig')}
                          >
                            <div className="relative">
                              <span className="absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground text-sm pointer-events-none select-none">
                                {currencySymbol}
                              </span>
                              <Input
                                id="payoutPerTransaction"
                                type="number"
                                min="0"
                                step="0.01"
                                style={{ paddingLeft: '1.1rem' }}
                                value={formData.incentiveConfig?.payoutPerTransaction ?? ''}
                                onChange={(e) =>
                                  updateIncentiveConfig(
                                    'payoutPerTransaction',
                                    parseFloat(e.target.value) || 0
                                  )
                                }
                              />
                            </div>
                          </FormField>
                          {renderConversionTypeOptions(regType.id)}
                        </>
                      )}

                      {regType.id === 'saleFixedPerProduct' && (
                        <>
                          <FormField
                            label="Payout Amount"
                            htmlFor="payoutPerProduct"
                            required
                            error={getFieldError(validationErrors, 'incentiveConfig')}
                          >
                            <div className="relative">
                              <span className="absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground text-sm pointer-events-none select-none">
                                {currencySymbol}
                              </span>
                              <Input
                                id="payoutPerProduct"
                                type="number"
                                min="0"
                                step="0.01"
                                style={{ paddingLeft: '1.1rem' }}
                                value={formData.incentiveConfig?.payoutPerProduct ?? ''}
                                onChange={(e) =>
                                  updateIncentiveConfig(
                                    'payoutPerProduct',
                                    parseFloat(e.target.value) || 0
                                  )
                                }
                              />
                            </div>
                          </FormField>
                          {renderConversionTypeOptions(regType.id)}
                        </>
                      )}

                      {regType.id === 'leadFixed' && (
                        <>
                          <FormField
                            label="Payout Amount"
                            htmlFor="payoutPerLead"
                            required
                            error={getFieldError(validationErrors, 'incentiveConfig')}
                          >
                            <div className="relative">
                              <span className="absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground text-sm pointer-events-none select-none">
                                {currencySymbol}
                              </span>
                              <Input
                                id="payoutPerLead"
                                type="number"
                                min="0"
                                step="0.01"
                                style={{ paddingLeft: '1.1rem' }}
                                value={formData.incentiveConfig?.payoutPerLead ?? ''}
                                onChange={(e) =>
                                  updateIncentiveConfig('payoutPerLead', parseFloat(e.target.value) || 0)
                                }
                              />
                            </div>
                          </FormField>
                          <FormField
                            label="Lead Re-Qualification Window (Days)"
                            htmlFor="leadRequalificationDays"
                            description="How long before the same lead can qualify again."
                            error={getFieldError(validationErrors, 'incentiveConfig')}
                          >
                            <Input
                              id="leadRequalificationDays"
                              type="number"
                              min="0"
                              value={formData.incentiveConfig?.leadRequalificationDays ?? ''}
                              onChange={(e) =>
                                updateIncentiveConfig(
                                  'leadRequalificationDays',
                                  e.target.value ? parseInt(e.target.value) : undefined
                                )
                              }
                              placeholder={translate('e.g., 90')}
                            />
                          </FormField>
                          {renderConversionTypeOptions(regType.id)}
                        </>
                      )}
                    </div>
                  )}
                  </div>
                ))}
              </RadioGroup>
            )}
          </CardContent>
        </Card>

        {/* Only render when at least one action type is registered (tier-gated by the
            registry) — avoids an empty card / upsell on tiers with no actions. */}
        {registeredPostConversionActionTypes.length > 0 && (
          <Card
            id="post-conversion-actions"
            className={cn(
              'transition-all duration-300',
              highlightedSection === 'post-conversion-actions' && 'animate-glow ring-2 ring-primary',
              activeSection === 'post-conversion-actions' && 'ring-2 ring-primary/40'
            )}
          >
            <CardHeader>
              <CardTitle>{translate('Post-Conversion Actions')}</CardTitle>
              <CardDescription>
                {translate('Automatically run these actions whenever a conversion in this program is approved.')}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <RegistryActionSelector
                options={registeredPostConversionActionTypes}
                selected={formData.postConversionActions ?? []}
                onChange={(next) => updateField('postConversionActions', next)}
                loading={loadingStates.postConversionActionTypes}
                idPrefix="post-conversion-action"
              />
            </CardContent>
          </Card>
        )}

        <div className="flex gap-2">
          <Button type="submit" disabled={isSaveDisabled}>
            {isSubmitting ? 'Saving...' : isNew ? translate('Create') : translate('Update')}
          </Button>
          <Button type="button" variant="outline" onClick={() => navigate('/programs')}>
            {translate('Cancel')}
          </Button>
        </div>
        </form>

        {/* Sticky Flow Diagram Sidebar */}
        <aside className="hidden lg:block w-72 flex-shrink-0 sticky top-4 h-fit max-h-[calc(100vh-2rem)] overflow-y-auto">
          <ProgramFlowDiagram
            engagementTypes={Object.entries(formData.engagementTypes)
              .filter(([, config]) => config.enabled)
              .map(([type]) => type)}
            resolverType={formData.incentiveResolverType}
            incentiveType={formData.incentiveType}
            collaboratorGroupName={
              collaboratorMode === 'group' && formData.collaboratorGroupId
                ? collaboratorGroups.find((g) => g.id === formData.collaboratorGroupId)?.name ?? null
                : null
            }
            transactionCompilers={Object.entries(formData.transactionCompilers)
              .filter(([, enabled]) => enabled)
              .map(([type]) => type)}
            lineItemFilters={formData.transactionCompilers.includeLineItems ? {
              hasCategories: formData.lineItemCategories,
              hasSkus: formData.lineItemSkus,
              hasTypes: formData.lineItemTypes,
              productTypes: formData.lineItemTypes
                ? Object.entries(formData.lineItemProductTypes)
                    .filter(([, enabled]) => enabled)
                    .map(([type]) => type)
                : undefined,
              collaboratorOwned: formData.lineItemCollaboratorOwned,
              categoryIds: formData.lineItemCategoryIds,
              skuList: formData.lineItemSkuList,
            } : undefined}
            commissionConfig={{
              transactionPercent: formData.incentiveConfig?.transactionPercent,
              payoutPerTransaction: formData.incentiveConfig?.payoutPerTransaction,
              payoutPerProduct: formData.incentiveConfig?.payoutPerProduct,
              payoutPerLead: formData.incentiveConfig?.payoutPerLead,
            }}
            currency={formData.units}
            currencySymbol={currencySymbol}
            conversionTypes={formData.incentiveConfig?.activeConversionTypes}
            postConversionActions={formData.postConversionActions}
            engagementFilters={formData.engagementFilters}
            engagementFilterLabels={engagementFilterLabels}
            onStepClick={scrollToSection}
            activeSection={activeSection}
          />
        </aside>
      </div>

      {/* Help Drawer for detailed content */}
      <HelpDrawer
        topic={helpDrawerTopic}
        open={!!helpDrawerTopic}
        onOpenChange={(open) => !open && setHelpDrawerTopic(null)}
      />

      {/* Confirmation dialog for All Get Paid */}
      <Dialog open={showAllGetPaidConfirm} onOpenChange={setShowAllGetPaidConfirm}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Confirm: All Get Paid</DialogTitle>
            <DialogDescription className="space-y-3 pt-2">
              <p>
                <strong>This attribution model pays the FULL commission to EVERY collaborator.</strong>
              </p>
              <p>
                Example: If your commission is $100 per order and 3 collaborators have engagements,
                you will pay <strong>$300 total</strong> ($100 × 3 collaborators).
              </p>
              <p className="text-amber-600">
                This is not a split. Your payout costs multiply with each engaged collaborator.
              </p>
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button
              variant="outline"
              onClick={() => {
                setShowAllGetPaidConfirm(false)
                setPendingResolverType(null)
              }}
            >
              {translate('Cancel')}
            </Button>
            <Button
              onClick={() => {
                if (pendingResolverType) {
                  updateField('incentiveResolverType', pendingResolverType)
                }
                setShowAllGetPaidConfirm(false)
                setPendingResolverType(null)
              }}
            >
              I Understand, Enable It
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Confirmation dialog for including taxes */}
      <Dialog open={showTaxesConfirm} onOpenChange={setShowTaxesConfirm}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Include Taxes in Commission?</DialogTitle>
            <DialogDescription className="space-y-3 pt-2">
              <p>
                Including taxes means you will pay commissions on amounts that are typically
                passed directly to the government.
              </p>
              <p>
                Most programs exclude taxes. If you enable this, your total commission costs
                will increase.
              </p>
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button
              variant="outline"
              onClick={() => {
                setShowTaxesConfirm(false)
                setPendingTaxesEnabled(null)
              }}
            >
              {translate('Cancel')}
            </Button>
            <Button
              onClick={() => {
                if (pendingTaxesEnabled !== null) {
                  updateTransactionCompiler('includeTaxes', pendingTaxesEnabled)
                }
                setShowTaxesConfirm(false)
                setPendingTaxesEnabled(null)
              }}
            >
              Include Taxes
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
