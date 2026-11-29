import { useEffect, useMemo, useRef, useState } from 'react'
import { toast } from 'sonner'
import type { ReactNode } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import type { Program, ProgramInput, ProgramStatus } from '@core/types/program'
import { formatMoney } from '@core/utils/currency'
import { ApiRequestError } from '@service/api/client'
import { programsApi } from '@service/api/programs'
import { moneyInvitesApi } from '@service/api/moneyInvites'
import { useMoneyInviteConfirm } from '@service/components/editor/MoneyInviteConfirm'
import { programMoneyInviteDraft } from './moneyInviteDraft'
import { EditorSectionCard } from '@service/components/editor/EditorSectionCard'
import { EditorChartSection } from '@service/components/editor/EditorChartSection'
import { useChartSectionOpen } from '@service/components/editor/useChartSectionOpen'
import { EditorFooterBar } from '@service/components/editor/FieldGrid'
import { EditorStepBar } from '@service/components/editor/EditorStepBar'
import { StepExplainerCard, WizardColumns, WizardStepHeading } from '@service/components/editor/WizardLayout'
import { hasCollaboratorGroupChoice, withStagedEarners } from '@service/components/editor/earners'
import { createSerialSaver } from '@service/components/editor/serial-save'
import { cardPrompt, StepsNeedingAnswer, useStepsNeedingAnswer } from '@service/components/editor/stepsNeedingAnswer'
import { useLeavePageWarning } from '@service/components/editor/useLeavePageWarning'
import { useTouchedErrors } from '@service/components/editor/useTouchedErrors'
import { HelpDrawer, ProgramFlowDiagram, type HelpTopic } from '@service/components/help'
import { programStepDocs } from '@service/components/help/wizard-step-docs'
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
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'
import { API_LIMITS, maxLength, required, validate, wholeNumberInRange } from '@service/lib/validation'
import { unmetRequirements } from '@service/utils/form-requirements'
import { inOrderOf, programEditValues } from '../ProgramsEditScreen'
import { ProgramStatusBadge } from '../ProgramStatusBadge'
import { useProgramPropertiesDraft } from '../useProgramPropertiesDraft'
import { incentiveConfigWithNumbers } from './draftSetup'
import { newProgramValues, programPayload, type ProgramEditorValues } from './programEditorValues'
import { ProgramPreviewDialog } from './ProgramPreviewDialog'
import { programRulesSummary, programSectionSummary } from './programSections'
import { ProgramSectionBody } from './ProgramSectionBody'
import {
  DEFAULTABLE_STEPS,
  firstUnfinishedStep,
  isStepDone,
  progressAfterLeaving,
  programWizardSteps,
  stepForMissing,
  type ProgramWizardStepKey,
} from './programWizard'
import { useProgramEditorData } from './useProgramEditorData'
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

/** What the wizard shows in a red box: the server's words, and the step they belong to when one does. */
interface WizardProblem {
  message: string
  step?: ProgramWizardStepKey
}

const freshValues = (): ProgramEditorValues => ({ ...newProgramValues(), status: 'active' })

/**
 * The stepped create wizard for programs, at `/programs/new` and, for a
 * draft, `/programs/:id/setup`.
 *
 * - The step bar (EditorStepBar, "Program setup steps") lists
 *   `programWizardSteps(i18n)` as numbers, and WizardStepHeading under it
 *   names the step on screen as an action, such as "Step 3 of 9" and
 *   "Choose engagement types". Each step is an EditorSectionCard in its
 *   `step` variant, with no summaries. Every string on screen goes through
 *   `useTranslation()`.
 * - The step's explainer line (`programStepDocs`) sits under the step
 *   heading. WizardColumns puts the step first, then the program's
 *   flowchart (ProgramFlowDiagram) in a chart section that starts open,
 *   drawn from the unsaved values and redrawn as each step changes them,
 *   with the step's cards ringed. Once the program has a name, "See how this
 *   works with your other programs" in the chart section's header opens
 *   ProgramPreviewDialog in place.
 * - The first time the person leaves Basics with a name, the wizard creates
 *   the draft with `POST /programs`, sending `status: 'draft'`. Continue
 *   waits while that request is pending. Every later step updates the
 *   program by its id. A refusal shows the server's message in an element
 *   with `role="alert"`, keeps the person on the step with their input and
 *   leaves Continue enabled. The wizard sends nothing on its own, so a
 *   repeat create is the person's own Continue.
 * - Every save goes through one `createSerialSaver` per session: the create,
 *   every step change (`PUT /programs/:id` with `status: 'draft'` and
 *   `setupProgress`), "Save and finish later" and the final "Create program"
 *   or "Finish setup". Continue, the step bar and the save buttons wait while
 *   a save is pending.
 * - "Save and finish later" saves the same way and goes to the programs list
 *   once the save succeeds. "Cancel" goes to the list without saving the
 *   step on screen, after the leave warning when that step holds input.
 * - Opened at `/programs/:id/setup`, it loads the draft and opens
 *   `firstUnfinishedStep`. A program that is not a draft goes to its edit
 *   screen.
 * - Review lists the key facts, each with a "Change {label}" button back to
 *   its step.
 * - "Create program" (or "Finish setup") saves with the status chosen in
 *   Basics, `active` by default, then opens the program's view screen. A 422
 *   `PROGRAM_NOT_READY` opens `stepForMissing(missing)` with the message.
 *
 * Outside this component, the same change adds `/programs/:id/setup` to the
 * Cloud, dev and WordPress routers. The list and view screens show a draft's
 * Draft badge and "Continue setup" in place of Edit.
 */
export function ProgramCreateWizard(): ReactNode {
  const i18n = useTranslation()
  const { translate } = i18n
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()
  const { id: idParam } = useParams<{ id: string }>()
  const paramId = idParam === undefined ? null : Number(idParam)

  const [values, setValues] = useState<ProgramEditorValues>(freshValues)
  const [baseline, setBaseline] = useState(() => JSON.stringify(values))
  const [step, setStep] = useState<ProgramWizardStepKey>('basics')
  const [programId, setProgramId] = useState<number | null>(null)
  const [savedName, setSavedName] = useState('')
  const [load, setLoad] = useState<'ready' | 'loading' | 'failed' | 'live'>(paramId === null ? 'ready' : 'loading')
  const [loadError, setLoadError] = useState('')
  const [saving, setSaving] = useState(false)
  const [problem, setProblem] = useState<WizardProblem | null>(null)
  const [destination, setDestination] = useState<string | null>(null)
  const [previewOpen, setPreviewOpen] = useState(false)
  const [helpTopic, setHelpTopic] = useState<HelpTopic | null>(null)
  const [propertiesError, setPropertiesError] = useState<string | null>(null)
  const [programGroupFailure, setProgramGroupFailure] = useState<ProgramGroupSaved<Program> | null>(null)
  const [collaboratorGroupError, setCollaboratorGroupError] = useState<ReactNode | CollaboratorGroupCleanupError>()
  const needs = useStepsNeedingAnswer()
  const chart = useChartSectionOpen('siren.chart.program.create', true)

  const fieldErrors = useTouchedErrors<ProgramWizardStepKey>()
  const data = useProgramEditorData(values.earners)
  const { staged } = data
  const programGroupWrites = useProgramGroupStore({
    ownerId: programId,
    previousGroupId: values.programGroupOriginalId,
    initialGroupIds: data.programGroups.map((group) => group.id),
  })
  const collaboratorGroupWrites = useCollaboratorGroupStore({ ownerType: 'program', ownerId: programId })
  const programProperties = useProgramPropertiesDraft(isWordPress ? undefined : programId)

  // One saver for the whole session. The id the saver writes to is
  // read when a save goes out, so a save that waited behind the create updates the draft.
  const idRef = useRef<number | null>(null)
  const [saver] = useState(() =>
    createSerialSaver<ProgramInput, Program>(async (input) => {
      if (idRef.current !== null) return programsApi.update(idRef.current, input)
      const program = await programsApi.create(input)
      idRef.current = program.id
      return program
    }),
  )

  // A draft opened at its setup address loads into the wizard. A program the
  // wizard created itself is already in it.
  useEffect(() => {
    if (paramId === null || paramId === idRef.current) return

    let cancelled = false
    setLoad('loading')
    programsApi
      .get(paramId)
      .then((program) => {
        if (cancelled) return
        if (program.status !== 'draft') {
          setLoad('live')
          return
        }
        // The status the person picked in Basics is the one the program goes live with.
        const read = programEditValues(program)
        const defaults = newProgramValues()
        const loaded: ProgramEditorValues = {
          ...read,
          status: 'active',
          // A draft made with a name alone holds no incentive or attribution yet, so the step starts from the defaults.
          incentiveType: read.incentiveType || defaults.incentiveType,
          incentiveResolverType: read.incentiveResolverType || defaults.incentiveResolverType,
          incentiveConfig: incentiveConfigWithNumbers(read.incentiveConfig),
        }
        idRef.current = program.id
        setValues(loaded)
        setBaseline(JSON.stringify(loaded))
        setProgramId(program.id)
        setSavedName(program.name)
        setStep(firstUnfinishedStep(loaded))
        setLoad('ready')
      })
      .catch((error: unknown) => {
        if (cancelled) return
        setLoadError(error instanceof Error ? error.message : translate('Failed to load this program.'))
        setLoad('failed')
      })

    return () => {
      cancelled = true
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- Load again only when the address names another program.
  }, [paramId])

  const stagedValues = useMemo(() => ({ ...values, earners: withStagedEarners(values.earners, staged) }), [values, staged])

  const dirty =
    saving || staged.pendingCount > 0 || (!isWordPress && programProperties.isDirty) || JSON.stringify(values) !== baseline
  const warning = useLeavePageWarning(dirty)

  // Moves on once the save has settled, so the leave warning no longer holds the move.
  useEffect(() => {
    if (destination !== null && !dirty) navigate(destination, { replace: true })
  }, [destination, dirty, navigate])

  const steps = programWizardSteps(i18n)
  const stepDocs = programStepDocs(i18n)
  const index = Math.max(0, steps.findIndex((entry) => entry.key === step))
  const current = steps[index]
  const section = current.section
  const onReview = step === 'review'

  const errors = validate({ name: values.name, description: values.description, units: values.units, expirationDays: values.expirationDays ?? undefined }, [
    { field: 'name', validate: required(translate('Program name is required')) },
    { field: 'name', validate: maxLength(API_LIMITS.TEXT_LENGTH, translate('Program name must be 255 characters or fewer')) },
    { field: 'description', validate: maxLength(API_LIMITS.TEXT_LENGTH, translate('Description must be 255 characters or fewer')) },
    { field: 'expirationDays', validate: wholeNumberInRange(0, API_LIMITS.MAX_DAYS, translate('Expiration days must be a whole number from 0 to 3650')) },
  ]).errors
  const basicsRequirements = unmetRequirements([
    [values.name.trim() !== '', { key: 'name', message: translate('Enter a name'), targetId: 'sec-basics' }],
    [values.units !== '', { key: 'units', message: translate('Choose a currency'), targetId: 'sec-basics' }],
  ])
  const blocked = step === 'basics' && (basicsRequirements.length > 0 || errors.length > 0)

  /** What a save sends: the values as the server wants them, with the staged collaborator picks in. */
  const inputFor = (source: ProgramEditorValues, status: ProgramStatus, setupProgress: string[]): ProgramInput => {
    const available = new Set(data.engagementTypes.map((type) => type.id))
    const sendable: ProgramEditorValues = {
      ...source,
      earners: withStagedEarners(source.earners, staged),
      setupProgress,
      engagementTypes: Object.fromEntries(Object.entries(source.engagementTypes).filter(([type]) => available.size === 0 || available.has(type))),
      transactionCompilers: inOrderOf(source.transactionCompilers, data.transactionCompilers.map((compiler) => compiler.id)),
    }
    const input = programPayload(sendable, { status, canUseCustomerFilters: data.canUseCustomerFilters })
    if (input.units === '') delete (input as Partial<ProgramInput>).units

    return input
  }

  /**
   * Saves `source` through the session's saver, then records what was saved as
   * the new starting point. Returns the program, or null after showing why not.
   */
  const persist = async (status: ProgramStatus, setupProgress: string[], writeProgramGroup = false): Promise<Program | null> => {
    const source = values
    const finalEarners = withStagedEarners(source.earners, staged)
    setSaving(true)
    setProblem(null)
    setPropertiesError(null)

    try {
      const input = inputFor(source, status, setupProgress)
      if (!writeProgramGroup) {
        const programInput = { ...input }
        delete programInput.programGroupId
        const program = await saver.save(programInput)

        if (!isWordPress && programProperties.isDirty) {
          try {
            await programProperties.save(program.id)
          } catch (error) {
            setPropertiesError(error instanceof Error ? error.message : translate('Failed to save where this program runs.'))
          }
        }

        staged.reset()
        const saved: ProgramEditorValues = {
          ...source,
          earners: finalEarners,
          setupProgress: status === 'draft' ? setupProgress : source.setupProgress,
        }
        setValues((current) => ({ ...current, earners: finalEarners, setupProgress: saved.setupProgress }))
        setBaseline(JSON.stringify(saved))
        setProgramId(program.id)
        setSavedName(source.name)
        return program
      }

      const collaboratorGroupChoice = collaboratorGroupChoiceOf(source.earners)
      const savedCollaboratorGroup = await saveOwnerWithCollaboratorGroup(
        collaboratorGroupChoice,
        collaboratorGroupWrites.store,
        (collaboratorGroupId) => saveProgramWithProgramGroup(
          source.programGroupChoice,
          programGroupWrites.store,
          (recordId) => {
            const programInput: ProgramInput = { ...input, programGroupId: recordId, collaboratorGroupId }
            if (source.programGroupChoice.kind === 'new') delete programInput.programGroupId
            return saver.save(programInput)
          },
          (program) => program.id,
        ),
        (answer) => answer.result.id,
      )
      const savedGroup = savedCollaboratorGroup.result
      const program = savedGroup.result
      const collaboratorGroupSaved = savedCollaboratorGroup.write !== 'failed' && savedCollaboratorGroup.write !== 'declined'
      setCollaboratorGroupError(
        savedCollaboratorGroup.write === 'failed'
          ? translate('The program was saved, but the collaborator group was not. Try saving again.')
          : savedCollaboratorGroup.write === 'declined'
            ? translate('The program was saved. The collaborator group was not changed.')
            : undefined,
      )
      const groupSaved = savedGroup.write !== 'failed' && savedGroup.write !== 'declined'
      const programGroupChoice = groupSaved
        ? savedGroup.recordId === null ? ({ kind: 'none' } as const) : ({ kind: 'picked', id: savedGroup.recordId } as const)
        : source.programGroupChoice
      if (savedGroup.write === 'failed') {
        setProgramGroupFailure(savedGroup)
        setProblem({ message: translate("The program was saved, but the program group wasn't. Retry the group save.") })
      } else {
        setProgramGroupFailure(null)
        if (savedGroup.write === 'declined') setProblem({ message: translate("The program was saved. The program group wasn't changed.") })
      }

      // Where the program runs has its own endpoint, so it saves after the program exists.
      if (!isWordPress && programProperties.isDirty) {
        try {
          await programProperties.save(program.id)
        } catch (error) {
          setPropertiesError(error instanceof Error ? error.message : translate('Failed to save where this program runs.'))
        }
      }

      staged.reset()
      const savedId = groupSaved ? savedGroup.recordId : source.programGroupOriginalId
      const baselineChoice = savedId === null ? ({ kind: 'none' } as const) : ({ kind: 'picked', id: savedId } as const)
      const collaboratorGroupId = collaboratorGroupSaved ? savedCollaboratorGroup.recordId : finalEarners.collaboratorGroupId
      const nextCollaboratorGroupChoice = collaboratorGroupSaved
        ? collaboratorGroupId === null ? ({ kind: 'none' } as const) : ({ kind: 'picked', id: collaboratorGroupId } as const)
        : collaboratorGroupChoice
      const savedEarners = { ...finalEarners, collaboratorGroupId, collaboratorGroupChoice: nextCollaboratorGroupChoice }
      const saved: ProgramEditorValues = { ...source, programGroupChoice: baselineChoice, programGroupId: savedId, programGroupOriginalId: savedId, earners: savedEarners, setupProgress: status === 'draft' ? setupProgress : source.setupProgress }
      setValues((current) => ({ ...current, programGroupChoice, programGroupId: groupSaved ? savedGroup.recordId : current.programGroupId, programGroupOriginalId: savedId, earners: savedEarners, setupProgress: saved.setupProgress }))
      setBaseline(JSON.stringify(saved))
      setProgramId(program.id)
      setSavedName(source.name)

      return savedGroup.write === 'failed' || savedGroup.write === 'declined' || !collaboratorGroupSaved ? null : program
    } catch (error) {
      if (error instanceof CollaboratorGroupSaveCancelled) return null
      if (error instanceof CollaboratorGroupCleanupError) setCollaboratorGroupError(error)
      const message = error instanceof Error ? error.message : translate('The program could not be saved.')
      if (error instanceof ApiRequestError && error.code === 'PROGRAM_NOT_READY') {
        const missing = Array.isArray(error.data?.missing) ? (error.data.missing as string[]) : []
        const at = stepForMissing(missing)
        setStep(at)
        setProblem({ message, step: at })
      } else {
        setProblem({ message })
      }

      return null
    } finally {
      setSaving(false)
    }
  }

  const retryProgramGroup = async () => {
    if (!programGroupFailure?.retry) return
    setSaving(true)
    const retried = await programGroupFailure.retry()
    setSaving(false)
    if (retried.write === 'failed') {
      setProgramGroupFailure(retried)
      setProblem({ message: translate("The program group still wasn't saved. Try again.") })
      return
    }
    const programGroupChoice = retried.recordId === null ? ({ kind: 'none' } as const) : ({ kind: 'picked', id: retried.recordId } as const)
    setProgramGroupFailure(null)
    setProblem(null)
    setValues((current) => ({ ...current, programGroupChoice, programGroupId: retried.recordId, programGroupOriginalId: retried.recordId }))
    setBaseline((currentBaseline) => {
      const baselineValues = JSON.parse(currentBaseline) as ProgramEditorValues
      return JSON.stringify({ ...baselineValues, programGroupChoice, programGroupId: retried.recordId, programGroupOriginalId: retried.recordId })
    })
  }

  /** Saves the step the person is leaving as a draft. */
  const saveStep = (leaving: ProgramWizardStepKey) =>
    persist('draft', leaving === 'review' ? values.setupProgress : progressAfterLeaving(leaving, values))

  const goTo = async (target: ProgramWizardStepKey) => {
    if (saving || saver.isPending() || target === step) return
    fieldErrors.submit(step)
    if (blocked) {
      needs.press(basicsRequirements)
      return
    }
    const program = await saveStep(step)
    if (!program) return
    setStep(target)
    // A draft made on `/programs/new` moves to its own address, so a reload or Back keeps it.
    if (paramId === null) setDestination(`/programs/${program.id}/setup`)
  }

  const next = () => void goTo(steps[Math.min(index + 1, steps.length - 1)].key)

  const finishLater = async () => {
    fieldErrors.submit(step)
    if (saving || saver.isPending()) return
    if (blocked) {
      needs.press(basicsRequirements)
      return
    }
    const program = await saveStep(step)
    if (program) setDestination('/programs')
  }

  const liveStatus: ProgramStatus = values.status === 'draft' ? 'active' : values.status

  const takeLive = async () => {
    const program = await persist(liveStatus, values.setupProgress, true)
    if (program) {
      toast.success(translate('Program created successfully'))
      setDestination(`/programs/${program.id}/view`)
    }
  }

  // Taking the program live can start paying its collaborators money, so Siren Cloud asks first.
  const moneyInvites = useMoneyInviteConfirm({
    preview: () => moneyInvitesApi.forProgram(programMoneyInviteDraft(inputFor(values, liveStatus, values.setupProgress), idRef.current)),
    save: takeLive,
    enabled: !isWordPress,
  })

  const finish = async () => {
    if (saving || saver.isPending()) return
    if (!hasCollaboratorGroupChoice(values.earners)) {
      setCollaboratorGroupError(translate('Choose a collaborator group'))
      setStep('who')
      return
    }
    setCollaboratorGroupError(undefined)
    await moneyInvites.request()
  }

  if (load === 'live' && paramId !== null) return <Navigate to={`/programs/${paramId}`} replace />
  if (load === 'loading') {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Loading program...')} />
      </div>
    )
  }
  if (load === 'failed') {
    return <div className="rounded-md bg-destructive/10 p-4 text-destructive">{loadError}</div>
  }

  const summaryLookups = data.lookups(
    i18n,
    isWordPress ? null : programProperties.reach === 'every' ? 'all' : programProperties.finalIds.map((id) => programProperties.properties?.find((property) => property.id === id)?.name ?? `#${id}`),
  )
  const doneSteps = steps.filter((entry) => isStepDone(entry.key, values)).map((entry) => entry.key)
  const isFinishing = programId !== null
  const showProblem = problem !== null && (problem.step === undefined || problem.step === step)

  // The program's flowchart, drawn from the unsaved values and redrawn as each step changes them.
  // Only the step on screen exists on the page, so its cards are read and not followed.
  const flowchart = (
    <ProgramFlowDiagram
      engagementTypes={Object.entries(values.engagementTypes)
        .filter(([, entry]) => entry.enabled)
        .map(([type]) => type)}
      engagementTypeNames={Object.fromEntries(data.engagementTypes.map((t) => [t.id, t.name]))}
      resolverType={values.incentiveResolverType}
      incentiveType={values.incentiveType}
      collaboratorGroupName={data.boundGroup ? data.boundGroup.name : null}
      collaboratorNames={stagedValues.earners.mode === 'direct' ? stagedValues.earners.collaboratorIds.map((id) => data.collaboratorName(id)) : []}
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
      activeSection={section ? `sec-${section}` : null}
    />
  )

  const stepBody = section ? (
    <EditorSectionCard id={current.key} title={current.title} technicalTerm={current.technicalTerm} planTag={current.plan === 'plus' && !data.canUseCustomerFilters ? translate('Plus') : undefined} summary="" open onOpenChange={() => {}} variant="step" tourSpot="program-wizard-step" needs={step === 'basics' ? cardPrompt(basicsRequirements, 'basics') : undefined}>
      <div onBlur={fieldErrors.onBlur}>
        <ProgramSectionBody
          sectionKey={section}
          rulesPart={step === 'rules' ? 'before' : step === 'after' ? 'after' : undefined}
          values={values}
          onChange={(update) => setValues(update)}
          data={data}
          errors={step === 'basics' || step === 'earn' || step === 'links' ? fieldErrors.visible(errors, step) : []}
          onLearnMore={setHelpTopic}
          properties={isWordPress ? undefined : { draft: programProperties, error: propertiesError }}
          creating
          ownerId={programId}
          programGroupError={programGroupFailure ? translate("The program group wasn't saved.") : undefined}
          onRetryProgramGroup={programGroupFailure?.retry ? () => void retryProgramGroup() : undefined}
          collaboratorGroupCopy={collaboratorGroupWrites.copy}
          collaboratorGroupError={collaboratorGroupError}
        />
      </div>
    </EditorSectionCard>
  ) : (
    <EditorSectionCard id="review" title={translate('Review')} summary="" open onOpenChange={() => {}} variant="step" tourSpot="program-wizard-review">
      <div className="space-y-4">
        <ul className="divide-y rounded-md border">
          {steps.flatMap((item) => (item.section === null ? [] : [{ ...item, section: item.section }])).map((item) => (
            <li key={item.key} className="flex items-start justify-between gap-4 p-3">
              <div className="min-w-0 space-y-0.5">
                <p className="text-sm font-medium">{item.shortLabel}</p>
                <p className="text-sm text-muted-foreground">
                  {item.key === 'rules' || item.key === 'after'
                    ? programRulesSummary(item.key === 'rules' ? 'before' : 'after', stagedValues, summaryLookups, i18n)
                    : programSectionSummary(item.section, stagedValues, summaryLookups, i18n, { choice: collaboratorGroupChoiceOf(stagedValues.earners), copy: collaboratorGroupWrites.copy })}
                </p>
              </div>
              <Button type="button" variant="outline" size="sm" disabled={saving} onClick={() => void goTo(item.key)}>
                {translate('Change {label}').replace('{label}', item.shortLabel)}
              </Button>
            </li>
          ))}
        </ul>
      </div>
    </EditorSectionCard>
  )

  return (
    <div className="flex flex-col gap-4 md:min-h-[calc(100vh-3rem)]">
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-2xl font-semibold">
          {isFinishing ? translate('Finish setting up {name}').replace('{name}', () => savedName) : translate('New Program')}
        </h1>
        {isFinishing ? <ProgramStatusBadge status="draft" /> : null}
      </div>

      <div data-tour="program-wizard-steps" className="space-y-3">
        <EditorStepBar
          label={translate('Program setup steps')}
          steps={steps.map((entry) => ({ key: entry.key, label: entry.label }))}
          current={step}
          done={doneSteps.filter((key) => key !== step)}
          numbersOnly
          onSelect={(key) => {
            void goTo(key as ProgramWizardStepKey)
            return false
          }}
        />
        <WizardStepHeading number={index + 1} total={steps.length} label={current.label} />
        <StepExplainerCard doc={stepDocs[step]} onLearnMore={setHelpTopic} />
      </div>

      <WizardColumns
        asideLabel={translate('How this program works')}
        step={
          <>
            {showProblem && (
              <div role="alert" className="rounded-md bg-destructive/10 p-4 text-destructive">
                {problem.message}
              </div>
            )}

            {stepBody}

          </>
        }
        aside={
          <EditorChartSection
            label={translate('How this program works')}
            showLabel={translate('Show how this program works')}
            open={chart.open}
            onOpenChange={chart.setOpen}
            actions={
              values.name.trim() !== '' && (
                <Button type="button" variant="outline" size="sm" onClick={() => setPreviewOpen(true)}>
                  {translate('See how this works with your other programs')}
                </Button>
              )
            }
          >
            {flowchart}
          </EditorChartSection>
        }
      />

      <EditorFooterBar>
        {index > 0 && (
          <Button type="button" variant="outline" disabled={saving} onClick={() => void goTo(steps[index - 1].key)}>
            {translate('Back')}
          </Button>
        )}
        {onReview ? (
          <Button type="button" data-tour="program-wizard-next" disabled={saving} onClick={() => void finish()}>
            {saving ? translate('Saving...') : isFinishing ? translate('Finish setup') : translate('Create program')}
          </Button>
        ) : (
          <Button type="button" data-tour="program-wizard-next" disabled={saving} onClick={next}>
            {translate('Continue')}
          </Button>
        )}
        {section && DEFAULTABLE_STEPS.includes(step) && (
          <Button type="button" variant="ghost" data-tour="program-wizard-defaults" disabled={saving} onClick={next}>
            {translate('Use the defaults')}
          </Button>
        )}
        <Button type="button" variant="ghost" data-tour="program-wizard-later" disabled={saving} onClick={() => void finishLater()}>
          {translate('Save and finish later')}
        </Button>
        <Button type="button" variant="ghost" onClick={() => navigate('/programs')}>
          {translate('Cancel')}
        </Button>
        <StepsNeedingAnswer message={needs.message(basicsRequirements)} />
      </EditorFooterBar>

      <HelpDrawer topic={helpTopic} open={!!helpTopic} onOpenChange={(isOpen) => !isOpen && setHelpTopic(null)} />

      <ProgramPreviewDialog open={previewOpen} onOpenChange={setPreviewOpen} values={stagedValues} programId={programId} settingUp />

      {moneyInvites.dialog}
      {collaboratorGroupWrites.dialog}
      {programGroupWrites.dialog}

      <Dialog open={warning.confirming} onOpenChange={(isOpen) => !isOpen && warning.stay()}>
        <DialogContent role="alertdialog">
          <DialogHeader>
            <DialogTitle>{translate('Leave without saving?')}</DialogTitle>
            <DialogDescription>{translate('You have changes that are not saved. If you leave now, they are lost.')}</DialogDescription>
          </DialogHeader>
          <DialogFooter className="flex-col gap-2 sm:flex-row sm:gap-0">
            <Button type="button" variant="outline" onClick={warning.stay}>
              {translate('Stay')}
            </Button>
            <Button type="button" onClick={warning.leave}>
              {translate('Leave')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
