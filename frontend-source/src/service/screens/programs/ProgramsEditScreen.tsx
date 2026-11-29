import { unmetRequirements } from '@service/utils/form-requirements'
import { useEffect, useState, useCallback, useRef, useMemo, type ReactNode } from 'react'
import { flushSync } from 'react-dom'
import { toast } from 'sonner'
import { useNavigate, useParams } from 'react-router-dom'
import { keepSavedSaleRules } from '@service/api/sale-rules'
import { } from '@service/utils/currency-formatter'
import { incentiveConfigAsNumbers } from '@core/utils/money'
import { formatMoney } from '@core/utils/currency'
import { } from '@service/components/ui/amount-input'
import { useProgramsStore } from '@service/stores/programs'
import { moneyInvitesApi } from '@service/api/moneyInvites'
import { useMoneyInviteConfirm } from '@service/components/editor/MoneyInviteConfirm'
import { changesMoneyInviteDraft, programMoneyInviteDraft } from './editor/moneyInviteDraft'
import { } from '@service/stores/registries'
import { } from '@service/stores/engagement-calculations'
import { } from '@service/components/CalculationStrategyPicker'
import { } from '@service/stores/collaborator-groups'
import { } from '@service/stores/collaborators'
import type { } from '@core/types/collaborator'
import type { } from '@core/types/program-group'
import type {
  IncentiveConfig,
  Program,
  ProgramInput,
  ProductType,
} from '@core/types/program'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import type { CollaboratorGroup } from '@core/types/collaborator-group'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  LoadingSpinner,
} from '@service/components/ui'
import type { } from '@service/components/data-table'
import { } from '@service/components/form-field'
import { } from '@service/components/commission-calculation'
import {
  validate,
  required,
  maxLength,
  wholeNumberInRange,
  hasAtMostDecimals,
  API_LIMITS,
  type ValidationError,
  type ValidationRule,
} from '@service/lib/validation'
import { HelpTooltip, HelpDrawer, ProgramFlowDiagram, type HelpTopic } from '@service/components/help'
import { } from '@service/components/registry-action-selector'
import { } from '@service/components/customer-filter-selector'
import { } from '@service/components/plan-upgrade-notice'
import { usePlatform } from '@service/contexts/platform'
import { } from './ProgramPropertiesCard'
import { useProgramPropertiesDraft } from './useProgramPropertiesDraft'
import { useTranslation } from '@service/i18n'
import { } from '@service/hooks/useCategoryFilterSupport'
import { } from '@service/components/CategoryFilterNotice'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'
import { EditorSectionCard } from '@service/components/editor/EditorSectionCard'
import { EditorChartSection } from '@service/components/editor/EditorChartSection'
import { useChartSectionOpen } from '@service/components/editor/useChartSectionOpen'
import { EditorFooterBar } from '@service/components/editor/FieldGrid'
import { cardPrompt, revealSection, StepsNeedingAnswer, useStepsNeedingAnswer } from '@service/components/editor/stepsNeedingAnswer'
import { cascadeSummary } from '@service/components/editor/cascade'
import { hasCollaboratorGroupChoice, withStagedEarners } from '@service/components/editor/earners'
import { EMPTY_LINE_ITEM_FILTERS } from '@service/components/editor/line-item-filters'
import { useLeavePageWarning } from '@service/components/editor/useLeavePageWarning'
import {
  newProgramValues,
  programEditorValuesFromProgram,
  programPayload,
  type ProgramEditorValues,
} from './editor/programEditorValues'
import { programSectionFacts } from './editor/programSectionFacts'
import { programSections, programSectionSummary, type ProgramSectionKey, type ProgramSummaryLookups } from './editor/programSections'
import { ProgramPreviewDialog } from './editor/ProgramPreviewDialog'
import { ProgramSectionBody } from './editor/ProgramSectionBody'
import { useProgramEditorData, type ProgramEditorData } from './editor/useProgramEditorData'
import { removedTriggers, unavailableTriggers } from '@service/components/kept-triggers/unavailableTriggers'
import { PlaceEnrollersCard } from '@service/screens/enrollers/PlaceEnrollersCard'
import { savedBoundGroup } from '@service/screens/enrollers/placeEnrollers'
import {
  saveProgramWithProgramGroup,
  useProgramGroupStore,
  type ProgramGroupSaved,
} from '@service/components/program-groups/ProgramGroupFieldSlot'
import {
  CollaboratorGroupCleanupError,
  CollaboratorGroupSaveCancelled,
  saveOwnerWithCollaboratorGroup,
  useCollaboratorGroupStore,
} from '@service/components/collaborator-groups/CollaboratorGroupFieldSlot'
import { collaboratorGroupChoiceOf } from '@service/components/editor/earners'

// The backend may return registry values as plain strings OR as {id, name} objects.
// This normalizes either format to a plain string ID.
function resolveRegistryId(value: unknown): string {
  if (typeof value === 'string') return value
  if (value && typeof value === 'object' && 'id' in value) return String((value as { id: unknown }).id)
  return ''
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

// ---------------------------------------------------------------------------
// Edit mode: one page of collapsible section cards.
// ---------------------------------------------------------------------------

/** A cascade strategy takes its points by level, `pointsAtLayer1` and on. */
function isCascadeOption(option: CalculationStrategyOption): boolean {
  return option.requiredArgs.some((arg) => /^pointsAtLayer\d+$/.test(arg))
}

/** The ids the stored compilers carry, whichever of the API's shapes they arrive in. */
function compilerIds(list: Program['transactionCompilers']): string[] {
  const ids: string[] = []
  for (const entry of list ?? []) {
    let id: string | undefined
    if (typeof entry === 'string') {
      id = entry
    } else if (typeof entry === 'object' && entry !== null) {
      const row = entry as Record<string, unknown>
      id = (row.compiler as string) || (row.id as string) || (row.type as string)
    }
    if (id && !ids.includes(id)) ids.push(id)
  }
  return ids
}

/**
 * A stored yes-or-no setting. The API answers config values as text, so a
 * setting that is on reads "1" and one that is off reads "".
 */
function storedFlag(value: unknown): boolean {
  return value === true || value === 1 || value === '1' || value === 'true'
}

/** The values of a saved program. A legacy program holding no compilers counts line items, as the registry defaults do. */
// eslint-disable-next-line react-refresh/only-export-components
export function programEditValues(program: Program): ProgramEditorValues {
  const stored = program.incentiveCalculation || program.incentiveConfig || {}
  const read = incentiveConfigAsNumbers({
    ...defaultFormData.incentiveConfig,
    ...Object.fromEntries(
      Object.entries(stored).filter(([key, value]) => {
        if (value === null || value === undefined) return false
        if (key === 'activeConversionTypes' && Array.isArray(value) && value.length === 0) return false
        return true
      }),
    ),
  })
  // The Rules card's checkbox and the save both need a boolean, so "1" reads as on.
  const config = { ...read, autoApprove: storedFlag(read.autoApprove) }
  const storedCompilers = compilerIds(program.transactionCompilers)
  const compilers = storedCompilers.length > 0 ? storedCompilers : ['includeLineItems']
  const values = programEditorValuesFromProgram({
    ...program,
    incentiveConfig: config,
    transactionCompilers: compilers,
  })

  return {
    ...values,
    incentiveType: resolveRegistryId(program.incentiveType),
    incentiveResolverType: resolveRegistryId(program.incentiveResolverType),
    // Line item filters count only while line items do.
    lineItemFilters: compilers.includes('includeLineItems') ? values.lineItemFilters : EMPTY_LINE_ITEM_FILTERS,
  }
}

/** Puts `list` in the order of `order`, ids it does not name last. */
// eslint-disable-next-line react-refresh/only-export-components
export function inOrderOf(list: string[], order: string[]): string[] {
  const rank = (id: string) => {
    const at = order.indexOf(id)
    return at === -1 ? order.length : at
  }
  return [...list].sort((a, b) => rank(a) - rank(b))
}

function ProgramEditCards({ programId }: { programId: number }) {
  const { translate, translatePlural } = useTranslation()
  const i18n = { translate, translatePlural }
  const { isWordPress } = usePlatform()
  const navigate = useNavigate()

  const programProperties = useProgramPropertiesDraft(isWordPress ? undefined : programId)
  const [propertiesError, setPropertiesError] = useState<string | null>(null)
  const propertiesProblem = programProperties.problem
  useEffect(() => {
    if (propertiesProblem === null) setPropertiesError(null)
  }, [propertiesProblem])

  const { current, isLoading, isSubmitting, error, fetchOne, update, clearCurrent, clearError } = useProgramsStore()

  const [values, setValues] = useState<ProgramEditorValues>(() => (current ? programEditValues(current) : { ...newProgramValues(), status: 'active' }))
  const [baseline, setBaseline] = useState(() => JSON.stringify(values))
  const [open, setOpen] = useState<Record<string, boolean>>({})
  const [validationErrors, setValidationErrors] = useState<ValidationError[]>([])
  const [helpDrawerTopic, setHelpDrawerTopic] = useState<HelpTopic | null>(null)
  const [activeSection, setActiveSection] = useState<string | null>(null)
  const [isScrolling, setIsScrolling] = useState(false)
  const [previewOpen, setPreviewOpen] = useState(false)
  const [programGroupFailure, setProgramGroupFailure] = useState<ProgramGroupSaved<Program | null> | null>(null)
  const [collaboratorGroupError, setCollaboratorGroupError] = useState<ReactNode | CollaboratorGroupCleanupError>()
  const [savedCollaboratorGroupSummary, setSavedCollaboratorGroupSummary] = useState<CollaboratorGroup | null>(null)
  const needs = useStepsNeedingAnswer()
  const chart = useChartSectionOpen('siren.chart.program.edit', false)

  // The registries, collaborators and groups every section reads, the same hook the create wizard calls.
  const data = useProgramEditorData(values.earners)
  const { staged: collaboratorStaged } = data
  const programGroupWrites = useProgramGroupStore({
    ownerId: programId,
    previousGroupId: values.programGroupOriginalId,
    initialGroupIds: data.programGroups.map((group) => group.id),
  })
  const collaboratorGroupWrites = useCollaboratorGroupStore({ ownerType: 'program', ownerId: programId })

  useEffect(() => {
    if (!savedCollaboratorGroupSummary) return
    const currentGroup = data.collaboratorGroups.find((group) => group.id === savedCollaboratorGroupSummary.id)
    if (currentGroup?.name === savedCollaboratorGroupSummary.name && currentGroup.structure === savedCollaboratorGroupSummary.structure && currentGroup.memberCount === savedCollaboratorGroupSummary.memberCount) {
      setSavedCollaboratorGroupSummary(null)
    }
  }, [data.collaboratorGroups, savedCollaboratorGroupSummary])

  useEffect(() => {
    clearError()
    fetchOne(programId)

    return () => {
      clearCurrent()
    }
  }, [programId, fetchOne, clearCurrent, clearError])

  // A loaded program becomes the editor's values. Nothing here reads a registry, so a
  // registry that answers late or not at all cannot leave a saved program unsavable.
  // A program that arrives again unchanged, as a second fetch does, leaves the person's edits alone.
  const baselineRef = useRef(baseline)
  // The chart opens by itself for a missing answer only once the loaded program is in
  // the editor, so the empty form shown for a moment before it arrives never opens it.
  const [holdsRecord, setHoldsRecord] = useState(current !== null)
  useEffect(() => {
    if (!current) return
    setHoldsRecord(true)
    const next = programEditValues(current)
    const nextJson = JSON.stringify(next)
    if (nextJson === baselineRef.current) return
    baselineRef.current = nextJson
    setValues(next)
    setBaseline(nextJson)
  }, [current])

  const stagedValues = useMemo(
    () => ({ ...values, earners: withStagedEarners(values.earners, collaboratorStaged) }),
    [values, collaboratorStaged],
  )

  const selectedCollaboratorNames = data.candidates
    .filter((c) => withStagedEarners(values.earners, collaboratorStaged).collaboratorIds.includes(c.id))
    .map((c) => collaboratorDisplayName(c))
  const pendingNames = collaboratorStaged.pendingAdditions.map((c) => collaboratorDisplayName(c))
  const diagramCollaboratorNames = values.earners.mode === 'direct'
    ? [...new Set([...selectedCollaboratorNames, ...pendingNames])]
    : []

  const dirty =
    JSON.stringify(values) !== baseline || collaboratorStaged.pendingCount > 0 || (!isWordPress && programProperties.isDirty)
  const leave = useLeavePageWarning(dirty)

  // Track which card is in view for the flowchart's ring.
  const programCardIds = ['basics', 'who', 'links', 'rules', 'credit', 'sale', 'earn'].map((key) => `sec-${key}`)
  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries) => {
        if (isScrolling) return
        let maxRatio = 0
        let mostVisible: string | null = null
        entries.forEach((entry) => {
          if (entry.isIntersecting && entry.intersectionRatio > maxRatio) {
            maxRatio = entry.intersectionRatio
            mostVisible = entry.target.id
          }
        })
        if (mostVisible) setActiveSection(mostVisible)
      },
      { threshold: [0, 0.25, 0.5, 0.75, 1], rootMargin: '-20% 0px -60% 0px' },
    )
    programCardIds.forEach((cardId) => {
      const element = document.getElementById(cardId)
      if (element) observer.observe(element)
    })

    return () => observer.disconnect()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isScrolling, isLoading])

  const setSectionOpen = useCallback((key: string, next: boolean) => setOpen((prev) => ({ ...prev, [key]: next })), [])

  // A chart step opens the card it names, scrolls to it and puts focus on its first field.
  const openSection = useCallback(
    (sectionId: string) => {
      setSectionOpen(sectionId.replace(/^sec-/, ''), true)
      if (!document.getElementById(sectionId)) return
      setIsScrolling(true)
      setActiveSection(sectionId)
      requestAnimationFrame(() => revealSection(sectionId))
      setTimeout(() => setIsScrolling(false), 1500)
    },
    [setSectionOpen],
  )

  // A program on a source that has no recurring or lead billing offers no such conversion type.
  const featureSupport = current?.featureSupport
  const sectionData: ProgramEditorData = {
    ...data,
    conversionTypesByIncentive: Object.fromEntries(
      Object.entries(data.conversionTypesByIncentive).map(([incentiveId, types]) => [
        incentiveId,
        types.filter((type) => !(featureSupport?.recurringCommissions === false && type === 'renewal') && !(featureSupport?.leads === false && type === 'lead')),
      ]),
    ),
  }

  // ---- what the form still needs ----------------------------------------------

  const hasEngagements = Object.values(values.engagementTypes).some((entry) => entry.enabled)
  const activeConversionTypes = Array.isArray(values.incentiveConfig.activeConversionTypes) ? values.incentiveConfig.activeConversionTypes : []
  const hasCompilers = values.transactionCompilers.length > 0
  const commissionConfigValid = (() => {
    const config = values.incentiveConfig
    switch (values.incentiveType) {
      case 'saleTransactionPercentage':
        return config.transactionPercent !== undefined && config.transactionPercent !== null && config.transactionPercent >= API_LIMITS.MIN_PERCENT && config.transactionPercent <= API_LIMITS.MAX_PERCENT
      case 'saleFixedPerTransaction':
        return config.payoutPerTransaction !== undefined && config.payoutPerTransaction !== null && config.payoutPerTransaction > 0
      case 'saleFixedPerProduct':
        return config.payoutPerProduct !== undefined && config.payoutPerProduct !== null && config.payoutPerProduct > 0
      case 'leadFixed':
        return config.payoutPerLead !== undefined && config.payoutPerLead !== null && config.payoutPerLead >= 0
      default:
        return true
    }
  })()

  const missingRequirements = unmetRequirements([
    [values.name.trim() !== '', { key: 'name', message: translate('Enter a name'), targetId: 'sec-basics' }],
    [Boolean(values.units), { key: 'units', message: translate('Choose a currency'), targetId: 'sec-basics' }],
    [
      hasCollaboratorGroupChoice(values.earners),
      {
        key: 'collaboratorGroup',
        message: translate('Choose a collaborator group'),
        targetId: 'sec-who',
      },
    ],
    [hasEngagements, { key: 'engagementTypes', message: translate('Select engagement type'), targetId: 'sec-links', step: 'engagements' }],
    [
      hasCompilers,
      {
        key: 'commissionComponents',
        message: translate('Choose which parts of a sale count'),
        targetId: 'sec-sale',
        step: 'compilers',
      },
    ],
    [
      commissionConfigValid,
      {
        key: 'commissionAmount',
        message: translate('Add a reward'),
        targetId: 'sec-earn',
        step: 'commission',
      },
    ],
    [
      activeConversionTypes.length > 0,
      { key: 'conversionTypes', message: translate('Select a conversion type'), targetId: 'sec-earn', step: 'commission' },
    ],
  ])

  // ---- save -------------------------------------------------------------------

  const validationRules = (): ValidationRule<Record<string, unknown>>[] => {
    const rules: ValidationRule<Record<string, unknown>>[] = [
      { field: 'name', validate: required(translate('Program name is required')) },
      { field: 'name', validate: maxLength(API_LIMITS.TEXT_LENGTH, translate('Program name must be 255 characters or fewer')) },
      { field: 'description', validate: maxLength(API_LIMITS.TEXT_LENGTH, translate('Description must be 255 characters or fewer')) },
      { field: 'units', validate: required(translate('Currency is required')) },
    ]
    const amountRule = (key: 'payoutPerTransaction' | 'payoutPerProduct', positive: boolean) => ({
      field: 'incentiveConfig',
      validate: (value: unknown) => {
        const amount = (value as IncentiveConfig | undefined)?.[key]
        if (amount === undefined || amount === null || (positive ? amount <= 0 : amount < 0)) {
          return positive ? translate('Reward amount must be greater than 0') : translate('Reward amount must be 0 or greater')
        }
        if (amount > API_LIMITS.MAX_MONEY_MAJOR) return translate('Reward amount must be 999,999,999.99 or less')
        return null
      },
    })

    if (values.incentiveType === 'saleTransactionPercentage') {
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const percent = (value as IncentiveConfig | undefined)?.transactionPercent
          if (percent === undefined || percent === null) return translate('Transaction percent is required')
          if (percent < API_LIMITS.MIN_PERCENT || percent > API_LIMITS.MAX_PERCENT) return translate('Percent must be between 0.01 and 100')
          if (!hasAtMostDecimals(percent, 2)) return translate('Percent can have at most 2 decimal places')
          return null
        },
      })
    }
    if (values.incentiveType === 'saleFixedPerTransaction') rules.push(amountRule('payoutPerTransaction', true))
    if (values.incentiveType === 'saleFixedPerProduct') rules.push(amountRule('payoutPerProduct', true))
    if (values.incentiveType === 'leadFixed') {
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const amount = (value as IncentiveConfig | undefined)?.payoutPerLead
          if (amount === undefined || amount === null || amount < 0) return translate('Reward amount must be 0 or greater')
          if (amount > API_LIMITS.MAX_MONEY_MAJOR) return translate('Reward amount must be 999,999,999.99 or less')
          return null
        },
      })
      rules.push({
        field: 'incentiveConfig',
        validate: (value) => {
          const days = (value as IncentiveConfig | undefined)?.leadRequalificationDays
          if (days !== undefined && days !== null && (!Number.isInteger(days) || days < 0 || days > API_LIMITS.MAX_DAYS)) {
            return translate('Lead re-qualification window must be a whole number of days from 0 to 3650')
          }
          return null
        },
      })
    }
    rules.push({
      field: 'expirationDays',
      validate: wholeNumberInRange(0, API_LIMITS.MAX_DAYS, translate('Expiration days must be a whole number from 0 to 3650')),
    })

    return rules
  }

  // The input a save is about to send, kept for the invite question that comes before it.
  const pendingInput = useRef<ProgramInput | null>(null)
  // And the form values it was built from, which the saved program's sale rules are kept from.
  const pendingSendable = useRef<ProgramEditorValues | null>(null)
  const moneyInvites = useMoneyInviteConfirm({
    preview: () => moneyInvitesApi.forProgram(programMoneyInviteDraft(pendingInput.current as ProgramInput, programId)),
    save: () => saveProgram(pendingInput.current as ProgramInput, pendingSendable.current as ProgramEditorValues),
    enabled: !isWordPress,
  })

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    // Nothing is saved while a step needs an answer. When a chart step needs one, the press opens the
    // chart, which highlights it, then takes the person to the first. A missing name has no step, so
    // the press goes to its card header and leaves the chart as it was.
    if (missingRequirements.some((requirement) => requirement.step)) flushSync(() => chart.reveal())
    if (needs.press(missingRequirements)) return

    const result = validate<Record<string, unknown>>(
      {
        name: values.name,
        description: values.description,
        units: values.units,
        incentiveConfig: values.incentiveConfig,
        expirationDays: values.expirationDays ?? undefined,
      },
      validationRules(),
    )
    setValidationErrors(result.errors)
    if (!result.valid) return

    // Where the program runs is saved with the rest, so a choice that cannot be saved stops the save.
    if (!isWordPress && programProperties.error === null && programProperties.problem !== null) {
      setPropertiesError(programProperties.problem)
      return
    }
    setPropertiesError(null)

    // Only engagement types the backend registers are sent. When the registry never loaded
    // there is nothing to check against, so keep what the program already holds.
    const availableIds = new Set(data.engagementTypes.map((t) => t.id))
    const triggersKnown = availableIds.size > 0
    const sendable: ProgramEditorValues = {
      ...stagedValues,
      engagementTypes: Object.fromEntries(Object.entries(stagedValues.engagementTypes).filter(([type]) => availableIds.has(type))),
      transactionCompilers: inOrderOf(stagedValues.transactionCompilers, data.transactionCompilers.map((c) => c.id)),
    }
    const payload = programPayload(sendable, { status: values.status, canUseCustomerFilters: data.canUseCustomerFilters })
    // A save always names these two, empty when they are not set, as the form has always sent them.
    const input: ProgramInput = { ...payload, programGroupId: payload.programGroupId, lineItemFilters: payload.lineItemFilters }
    // Until the registry has loaded nothing can be checked, so the save sends no triggers and the
    // server leaves the program's triggers as they are. A trigger the program holds that this setup
    // doesn't offer is kept by the server unless the person removed it.
    if (!triggersKnown) delete input.engagementTypes
    const removedEngagementTypes = removedTriggers(
      unavailableTriggers(
        Object.entries(stagedValues.engagementTypes).map(([type]) => ({ type })),
        data.engagementTypes,
      ),
      stagedValues.engagementTypes,
    )
    if (removedEngagementTypes.length > 0) input.removedEngagementTypes = removedEngagementTypes

    // Siren Cloud asks first when the save changes who would start being paid money.
    if (!isWordPress && changesMoneyInviteDraft(input, current)) {
      pendingInput.current = input
      pendingSendable.current = sendable
      await moneyInvites.request()
      return
    }
    await saveProgram(input, sendable)
  }

  /** The update and what follows it, once any invite question has been answered. */
  const savedProgramGroupChoice = (saved: ProgramGroupSaved<unknown>) =>
    saved.recordId === null ? ({ kind: 'none' } as const) : ({ kind: 'picked', id: saved.recordId } as const)

  const retryProgramGroup = async () => {
    if (!programGroupFailure?.retry) return
    const retried = await programGroupFailure.retry()
    if (retried.write === 'failed') {
      setProgramGroupFailure(retried)
      return
    }
    const programGroupChoice = savedProgramGroupChoice(retried)
    setProgramGroupFailure(null)
    setValues((currentValues) => ({
      ...currentValues,
      programGroupChoice,
      programGroupId: retried.recordId,
      programGroupOriginalId: retried.recordId,
    }))
    setBaseline((currentBaseline) => {
      const baselineValues = JSON.parse(currentBaseline) as ProgramEditorValues
      const nextBaseline = JSON.stringify({ ...baselineValues, programGroupChoice, programGroupId: retried.recordId, programGroupOriginalId: retried.recordId })
      baselineRef.current = nextBaseline
      return nextBaseline
    })
  }

  const saveProgram = async (input: ProgramInput, sendable: ProgramEditorValues) => {
    let savedGroup: ProgramGroupSaved<Program | null>
    const collaboratorGroupChoice = collaboratorGroupChoiceOf(sendable.earners)
    let savedCollaboratorGroup
    try {
      savedCollaboratorGroup = await saveOwnerWithCollaboratorGroup(
        collaboratorGroupChoice,
        collaboratorGroupWrites.store,
        (collaboratorGroupId) => saveProgramWithProgramGroup(
          sendable.programGroupChoice,
          programGroupWrites.store,
          (recordId) => {
            const programInput: ProgramInput = { ...input, programGroupId: recordId, collaboratorGroupId }
            if (sendable.programGroupChoice.kind === 'new') delete programInput.programGroupId
            return update(programId, programInput)
          },
          () => programId,
        ),
        () => programId,
      )
      savedGroup = savedCollaboratorGroup.result
    } catch (failure) {
      if (failure instanceof CollaboratorGroupSaveCancelled) return
      // The store reports the error.
      setCollaboratorGroupError(failure instanceof CollaboratorGroupCleanupError ? failure : translate('The collaborator group could not be saved.'))
      return
    }

    const collaboratorGroupSaved = savedCollaboratorGroup.write !== 'failed' && savedCollaboratorGroup.write !== 'declined'
    if (savedCollaboratorGroup.group) setSavedCollaboratorGroupSummary(savedCollaboratorGroup.group)
    setCollaboratorGroupError(
      savedCollaboratorGroup.write === 'failed'
        ? translate('The program was saved, but the collaborator group was not. Try saving again.')
        : savedCollaboratorGroup.write === 'declined'
          ? translate('The program was saved. The collaborator group was not changed.')
          : undefined,
    )

    const saved = savedGroup.result
    const groupSaved = savedGroup.write !== 'failed' && savedGroup.write !== 'declined'
    const programGroupChoice = groupSaved ? savedProgramGroupChoice(savedGroup) : sendable.programGroupChoice
    if (savedGroup.write === 'failed') {
      setProgramGroupFailure(savedGroup)
      toast.error(translate("The program was saved, but the program group wasn't. Retry the group save."))
    } else {
      setProgramGroupFailure(null)
      if (savedGroup.write === 'declined') toast.info(translate("The program was saved. The program group wasn't changed."))
    }

    // What was just saved is the new baseline, so leaving afterwards asks nothing: the program as the
    // store read it back, which is what a reload shows, or the values sent when that read failed.
    collaboratorStaged.reset()
    const read = keepSavedSaleRules(saved ? programEditValues(saved) : values, sendable)
    const savedId = groupSaved ? savedGroup.recordId : sendable.programGroupOriginalId
    const baselineChoice = savedId === null ? ({ kind: 'none' } as const) : ({ kind: 'picked', id: savedId } as const)
    const collaboratorGroupId = collaboratorGroupSaved ? savedCollaboratorGroup.recordId : read.earners.collaboratorGroupId
    const nextCollaboratorGroupChoice = collaboratorGroupSaved
      ? collaboratorGroupId === null ? ({ kind: 'none' } as const) : ({ kind: 'picked', id: collaboratorGroupId } as const)
      : collaboratorGroupChoice
    const next = {
      ...read,
      earners: { ...read.earners, collaboratorGroupId, collaboratorGroupChoice: nextCollaboratorGroupChoice },
      programGroupChoice,
      programGroupId: groupSaved ? savedGroup.recordId : read.programGroupId,
      programGroupOriginalId: savedId,
    }
    const nextBaseline = { ...next, programGroupChoice: baselineChoice, programGroupId: savedId }
    baselineRef.current = JSON.stringify(nextBaseline)
    setValues(next)
    setBaseline(baselineRef.current)

    // Where the program runs has its own endpoint. A failure there keeps the form open.
    if (!isWordPress && programProperties.isDirty) {
      try {
        await programProperties.save(programId)
      } catch (err) {
        const message = err instanceof Error ? err.message : translate('Failed to save where this program runs.')
        setPropertiesError(message)
        toast.error(message)
        return
      }
    }
  }

  // ---- closed card sentences ---------------------------------------------------

  const summaryLookups: ProgramSummaryLookups = data.lookups(
    i18n,
    isWordPress
      ? null
      : programProperties.reach === 'every'
        ? 'all'
        : programProperties.finalIds.map((id) => programProperties.properties?.find((property) => property.id === id)?.name ?? `#${id}`),
  )

  // A cascade's levels ride on the closed Links card, since the card's own sentence
  // names only a fixed number of points.
  const cascadeSentences = Object.entries(stagedValues.engagementTypes)
    .filter(([, entry]) => {
      const option = data.engagementCalculationOptions.find((candidate) => candidate.id === entry.calculationType)
      return entry.enabled && option !== undefined && isCascadeOption(option)
    })
    .map(([, entry]) => `${cascadeSummary(entry.calculationArgs, i18n)}.`)

  const sectionList = programSections(i18n)
  const card = (key: ProgramSectionKey, help?: HelpTopic) => {
    const section = sectionList.find((entry) => entry.key === key)!
    return (
      <EditorSectionCard
        key={key}
        id={key}
        title={section.title}
        technicalTerm={section.technicalTerm}
        planTag={section.plan === 'plus' && !data.canUseCustomerFilters ? translate('Plus') : undefined}
        help={help ? <HelpTooltip topic={help} onLearnMore={setHelpDrawerTopic} /> : undefined}
        summary={[programSectionSummary(key, stagedValues, summaryLookups, i18n, { choice: collaboratorGroupChoiceOf(stagedValues.earners), copy: collaboratorGroupWrites.copy, saved: savedCollaboratorGroupSummary }), ...(key === 'links' ? cascadeSentences : [])].join(' ')}
        facts={programSectionFacts(key, stagedValues, summaryLookups, i18n, key === 'links' ? cascadeSentences : [])}
        open={open[key] === true}
        onOpenChange={(next) => setSectionOpen(key, next)}
        needs={cardPrompt(missingRequirements, key)}
        tourSpot={`program-card-${key}`}
      >
        <ProgramSectionBody
          sectionKey={key}
          values={values}
          onChange={(change) => setValues(change)}
          data={sectionData}
          errors={validationErrors}
          onLearnMore={setHelpDrawerTopic}
          properties={isWordPress ? undefined : { draft: programProperties, error: propertiesError }}
          runningPostConversionActions={current?.postConversionActions ?? []}
          engagementTitles="registered"
          ownerId={programId}
          programGroupError={programGroupFailure ? translate("The program group wasn't saved.") : undefined}
          onRetryProgramGroup={programGroupFailure?.retry ? () => void retryProgramGroup() : undefined}
          collaboratorGroupCopy={collaboratorGroupWrites.copy}
          collaboratorGroupError={collaboratorGroupError}
        />
      </EditorSectionCard>
    )
  }

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  return (
    <div>
      <h1 className="mb-4 text-2xl font-semibold">{translate('Edit Program')}</h1>

      {error && <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">{error}</div>}

      <div className="flex flex-col gap-4">
        <EditorChartSection
          label={translate('How this program works')}
          showLabel={translate('Show how this program works')}
          open={chart.open}
          onOpenChange={chart.setOpen}
          revealFor={holdsRecord ? missingRequirements.filter((requirement) => requirement.step).map((requirement) => requirement.key).join(' ') : ''}
          onReveal={chart.reveal}
          tourSpot="program-flowchart"
          actions={
            <Button type="button" variant="outline" size="sm" onClick={() => setPreviewOpen(true)}>
              {translate('See how this works with your other programs')}
            </Button>
          }
        >
          <aside aria-label={translate('How this program works')} className="w-full space-y-3">
            <ProgramFlowDiagram
              engagementTypes={Object.entries(values.engagementTypes)
                .filter(([, entry]) => entry.enabled)
                .map(([type]) => type)}
              engagementTypeNames={Object.fromEntries(data.engagementTypes.map((t) => [t.id, t.name]))}
              resolverType={values.incentiveResolverType}
              incentiveType={values.incentiveType}
              collaboratorGroupName={data.boundGroup ? data.boundGroup.name : null}
              collaboratorNames={diagramCollaboratorNames}
              transactionCompilers={values.transactionCompilers}
              formRequiresCompilers
              lineItemFilters={
                values.transactionCompilers.includes('includeLineItems')
                  ? {
                      hasCategories: values.lineItemFilters.inCategories.length > 0,
                      hasSkus: values.lineItemFilters.withSkus.length > 0,
                      hasTypes: values.lineItemFilters.withTypes.length > 0,
                      productTypes: values.lineItemFilters.withTypes.length > 0 ? values.lineItemFilters.withTypes : undefined,
                      collaboratorOwned: values.lineItemFilters.collaboratorOwned,
                      categoryIds: values.lineItemFilters.inCategories.join(', '),
                      skuList: values.lineItemFilters.withSkus.join(', '),
                    }
                  : undefined
              }
              commissionConfig={{
                transactionPercent: values.incentiveConfig.transactionPercent,
                payoutPerTransaction: values.incentiveConfig.payoutPerTransaction,
                payoutPerProduct: values.incentiveConfig.payoutPerProduct,
                payoutPerLead: values.incentiveConfig.payoutPerLead,
              }}
              formatAmount={(stored) => formatMoney(stored, values.units, { definitions: data.currencies })}
              conversionTypes={values.incentiveConfig.activeConversionTypes}
              postConversionActions={values.postConversionActions}
              engagementFilters={values.engagementFilters}
              engagementFilterLabels={data.engagementFilterLabels}
              onStepClick={openSection}
              activeSection={activeSection}
              showNeeds
            />
          </aside>
        </EditorChartSection>

        <form onSubmit={handleSubmit} className="flex w-full min-w-0 flex-1 flex-col">
          <div className="flex flex-col gap-3 [&>*]:min-w-0">
            {card('basics')}
            {import.meta.env.FEATURE_COLLABORATOR_GROUPS && card('who', 'what-is-collaborator-group')}
            {card('links', 'what-is-engagement')}
            {card('rules')}
            {card('credit', 'attribution-model')}
            {card('sale', 'commission-calculation')}
            {card('earn', 'incentive-structure')}
            {/* Read only: the rules that add people here or take them out, as the program is saved. */}
            <PlaceEnrollersCard kind="program" placeId={programId} boundGroup={savedBoundGroup(current?.collaboratorGroupId, data.collaboratorGroups)} onLearnMore={setHelpDrawerTopic} />
          </div>

          <EditorFooterBar data-tour="program-form-save">
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting ? translate('Saving...') : translate('Update')}
            </Button>
            <Button type="button" variant="outline" onClick={() => navigate('/programs')}>
              {translate('Cancel')}
            </Button>
            <StepsNeedingAnswer message={needs.message(missingRequirements)} />
          </EditorFooterBar>
        </form>
      </div>

      <HelpDrawer topic={helpDrawerTopic} open={!!helpDrawerTopic} onOpenChange={(isOpen) => !isOpen && setHelpDrawerTopic(null)} />

      <ProgramPreviewDialog open={previewOpen} onOpenChange={setPreviewOpen} values={stagedValues} programId={programId} />

      {moneyInvites.dialog}
      {collaboratorGroupWrites.dialog}
      {programGroupWrites.dialog}

      <Dialog open={leave.confirming} onOpenChange={(isOpen) => !isOpen && leave.stay()}>
        <DialogContent role="alertdialog">
          <DialogHeader>
            <DialogTitle>{translate('Leave without saving?')}</DialogTitle>
            <DialogDescription>{translate('You have changes that are not saved. If you leave now, they are lost.')}</DialogDescription>
          </DialogHeader>
          <DialogFooter className="flex-col gap-2 sm:flex-row sm:gap-0">
            <Button variant="outline" onClick={leave.stay}>
              {translate('Stay')}
            </Button>
            <Button onClick={leave.leave}>{translate('Leave')}</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}

/** Editing a program is one page of section cards. Creating one is the setup wizard's job. */
export function ProgramsEditScreen() {
  const { id } = useParams<{ id: string }>()

  return id ? <ProgramEditCards programId={Number(id)} /> : null
}
