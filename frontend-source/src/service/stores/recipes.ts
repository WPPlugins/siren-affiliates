import { create } from 'zustand'
import {
  previewRecipe,
  applyRecipe,
  getRecipeImport,
  RECIPE_ALREADY_APPLIED,
  type RecipeData,
  type PreviewResult,
  type ImportJobSnapshot,
  type RecipeImportOptions,
  type ValidationError,
} from '@service/api/recipes'
import { ApiRequestError } from '@service/api/client'
import type { CatalogRecipe } from '@service/api/catalog'
import { buildApplyPayload } from '@service/screens/recipes/catalog-taxonomy'

type RecipeImportStep = 'idle' | 'previewing' | 'ready' | 'applying' | 'error'

interface RecipeImportState {
  step: RecipeImportStep
  recipe: RecipeData | null
  preview: PreviewResult['preview'] | null
  lastJobId: string | null
  errors: ValidationError[]
  errorMessage: string | null
  /**
   * The importer's answers to the recipe's variables, each identifier to the
   * id of the record chosen for it. A fresh load and `reset` clear them.
   * `approve` sends them as the `variableAnswers` import option and leaves
   * the recipe as it came. They live only in this store, so a reload loses
   * them.
   */
  answers: Record<string, number>
  /**
   * The name of each chosen record, by identifier, kept with the answer so
   * the records step and Review show it after Back, a remount or a refusal,
   * whatever page of records the picker last loaded.
   */
  answerNames: Record<string, string>
  /**
   * The status of each chosen program, such as `inactive`, by identifier,
   * when the picker knew it. The records card and Review show it beside the
   * name. A program group has none.
   */
  answerStatuses: Record<string, string>
  /**
   * The options the entry point loaded the recipe with, such as Cloud
   * onboarding's `wizardImportOptions(slug)` (`configurationOnly` and an
   * `importKey`). Sent with every apply. Empty for an upload or a link.
   */
  importOptions: RecipeImportOptions
  /**
   * Where the last failure happened, so the screen words it: 'preview' for a
   * recipe that can't be imported, 'apply' for an import that failed. Null
   * when nothing failed.
   */
  failedAt: 'preview' | 'apply' | null
  /**
   * The catalog entry the wizard customizes, set by `loadFromCatalog`. Null
   * for an upload, a link or a handoff. Every other load and `reset` clear it.
   * The wizard reads its customizable fields and add-ons for the Customize
   * and Choose add-ons steps (packet B1).
   */
  catalogEntry: CatalogRecipe | null
  /**
   * True while `reviseRecipe` previews a changed recipe. The wizard stays on
   * screen and its Continue reads "Checking...".
   */
  revising: boolean
  /**
   * Which recipe the store holds, so a screen can tell it from the one its
   * address names: `recipe:<payload>` for a link or handoff, `catalog:<slug>`
   * for a catalog entry, and the `source` a `loadFromJson` caller passes,
   * `upload` by default. Every load sets it before it previews, and `reset`
   * clears it. A screen that finds another recipe here loads its own, which
   * replaces the recipe, answers, options and catalog entry together.
   */
  source: string | null

  /**
   * Record the record chosen for one variable, with its name and, for a
   * program, its status. An identifier the recipe doesn't declare is
   * ignored. Every variable is required, so nothing clears a single answer.
   */
  setAnswer: (key: string, recordId: number, name: string, status?: string) => void
  loadFromEncodedPayload: (encodedPayload: string) => Promise<void>
  /** Preview `recipe` with `options` and keep the options for the apply. `source` names the recipe, `upload` by default. */
  loadFromJson: (recipe: RecipeData, options?: RecipeImportOptions, source?: string) => Promise<void>
  /**
   * Open a catalog entry in the wizard (packet B1). It keeps `entry` as
   * `catalogEntry` and previews `buildApplyPayload(entry, defaults)`, the
   * entry's own defaults with no add-ons, with `options`, as `loadFromJson`
   * does. The preview tells the wizard which variables the recipe asks for
   * before anything is customized.
   */
  loadFromCatalog: (entry: CatalogRecipe, options?: RecipeImportOptions) => Promise<void>
  /**
   * Preview a changed version of the recipe already loaded, such as the
   * catalog recipe with the person's values and add-ons, while the wizard
   * stays on screen (packet B1). `step` stays 'ready' and `revising` is true
   * while it runs. On success it replaces `recipe` and `preview`, keeps each
   * answer and its name whose variable the new preview still lists, drops the
   * rest, clears `errors`, and resolves true. On a refusal it keeps the
   * previous `recipe` and `preview`, sets `errors` to the refusal and
   * resolves false, so the wizard shows each error on its field. Any other
   * failure sets `errorMessage` and resolves false. Import options are kept.
   */
  reviseRecipe: (recipe: RecipeData) => Promise<boolean>
  /**
   * Dispatch the apply task and return the created job snapshot. The caller
   * (typically the screen component) is expected to navigate to the detail
   * screen, which handles polling. The store only tracks the latest jobId
   * so successive reloads inside the upload flow don't lose it.
   *
   * It sends `applyRecipe(recipe, { ...importOptions, variableAnswers: answers })`.
   * While it runs, `step` is 'applying'. A 422 whose every error path starts
   * with `variableAnswers.` sets `step` back to 'ready' and keeps `errors`,
   * the answers and their names, so the wizard stays and shows each refusal
   * on its card. Any other failure sets 'error' with `failedAt` 'apply'. An
   * import key that was already used (RECIPE_ALREADY_APPLIED) is not a
   * failure: it reads the earlier job with `getRecipeImport(err.data.jobId)`
   * and returns that snapshot, as ReviewRecipe picks up an earlier import.
   */
  approve: () => Promise<ImportJobSnapshot | null>
  reset: () => void
}

/**
 * Decode a base64url-encoded JSON recipe payload. Accepts both standard base64
 * and base64url (URL-safe) variants so the website can emit either.
 */
function decodeRecipePayload(encoded: string): RecipeData {
  const normalized = encoded.replace(/-/g, '+').replace(/_/g, '/')
  const padLength = (4 - (normalized.length % 4)) % 4
  const padded = normalized + '='.repeat(padLength)

  let decoded: string
  try {
    decoded = typeof atob === 'function' ? atob(padded) : Buffer.from(padded, 'base64').toString('binary')
  } catch {
    throw new Error('Recipe payload is not valid base64.')
  }

  try {
    const bytes = Uint8Array.from(decoded, (c) => c.charCodeAt(0))
    const text = new TextDecoder().decode(bytes)
    return JSON.parse(text) as RecipeData
  } catch {
    throw new Error('Recipe payload is not valid JSON.')
  }
}

/**
 * Encode a recipe as base64url JSON, the form `/import?recipe=` reads. The
 * inverse of decodeRecipePayload, so a screen that holds a recipe with
 * variables, such as a website handoff, can hand it to the import wizard to
 * ask for the records.
 */
export function encodeRecipePayload(recipe: RecipeData): string {
  const bytes = new TextEncoder().encode(JSON.stringify(recipe))
  let binary = ''
  for (const byte of bytes) binary += String.fromCharCode(byte)
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

/** Whether a recipe asks the person for records of their own, such as a program. */
export function recipeHasVariables(recipe: { variables?: unknown } | null | undefined): boolean {
  const variables = recipe?.variables
  return typeof variables === 'object' && variables !== null && !Array.isArray(variables) && Object.keys(variables).length > 0
}

type StoreSetter = (partial: Partial<RecipeImportState>) => void

/**
 * A setter that writes only while the store still holds the recipe it began
 * with. A request that returns after a reset or another load would otherwise
 * put the old recipe's preview, refusal or job back.
 */
function setterFor(set: StoreSetter, get: () => RecipeImportState): StoreSetter {
  const source = get().source
  return (partial) => {
    if (get().source === source) set(partial)
  }
}

async function runPreview(set: StoreSetter, recipe: RecipeData, options?: RecipeImportOptions): Promise<void> {
  set({ recipe })
  try {
    // An upload or a link carries no options, so its preview request stays as it was.
    const response = await (options ? previewRecipe(recipe, options) : previewRecipe(recipe))
    set({ preview: response.preview, step: 'ready' })
  } catch (err) {
    if (err instanceof ApiRequestError && err.data?.errors) {
      set({
        step: 'error',
        failedAt: 'preview',
        errors: err.data.errors as ValidationError[],
        errorMessage: err.message,
      })
    } else {
      set({
        step: 'error',
        failedAt: 'preview',
        errorMessage: err instanceof Error ? err.message : 'Failed to preview recipe.',
      })
    }
  }
}

/** The answer prefix of every error path the apply's answer check writes. */
const ANSWER_PATH_PREFIX = 'variableAnswers.'

/**
 * True when every error refuses an answer and nothing else, so the person can
 * fix it by choosing again. An empty list is not such a refusal.
 */
export function refusesOnlyAnswers(errors: ValidationError[]): boolean {
  return errors.length > 0 && errors.every((error) => error.path.startsWith(ANSWER_PATH_PREFIX))
}

/** What a fresh load or a reset clears: the answers, the entry point's options and the catalog entry. */
const clearedAnswers = (): Pick<RecipeImportState, 'answers' | 'answerNames' | 'answerStatuses' | 'importOptions' | 'failedAt' | 'catalogEntry' | 'revising'> => ({
  answers: {},
  answerNames: {},
  answerStatuses: {},
  importOptions: {},
  failedAt: null,
  catalogEntry: null,
  revising: false,
})

/** A catalog entry's own values, before anyone changes them. */
export function catalogDefaults(entry: CatalogRecipe): Record<string, string | number> {
  return Object.fromEntries((entry.customizableFields ?? []).map((field) => [field.path, field.default]))
}

/** The answers whose variable a preview still lists, with their names and statuses. */
function answersStillAsked(
  { answers, answerNames, answerStatuses }: Pick<RecipeImportState, 'answers' | 'answerNames' | 'answerStatuses'>,
  preview: PreviewResult['preview'],
): Pick<RecipeImportState, 'answers' | 'answerNames' | 'answerStatuses'> {
  const listed = new Set((preview.variables ?? []).map((variable) => variable.key))
  const keep = <T,>(record: Record<string, T>) => Object.fromEntries(Object.entries(record).filter(([key]) => listed.has(key)))
  return { answers: keep(answers), answerNames: keep(answerNames), answerStatuses: keep(answerStatuses) }
}

export const useRecipeImportStore = create<RecipeImportState>((set, get) => ({
  step: 'idle',
  recipe: null,
  preview: null,
  lastJobId: null,
  errors: [],
  errorMessage: null,
  answers: {},
  answerNames: {},
  answerStatuses: {},
  importOptions: {},
  failedAt: null,
  catalogEntry: null,
  revising: false,
  source: null,

  setAnswer: (key, recordId, name, status) => {
    const declared = get().recipe?.variables ?? {}
    if (!Object.prototype.hasOwnProperty.call(declared, key)) return
    const { [key]: _dropped, ...otherStatuses } = get().answerStatuses
    set({
      answers: { ...get().answers, [key]: recordId },
      answerNames: { ...get().answerNames, [key]: name },
      answerStatuses: status ? { ...otherStatuses, [key]: status } : otherStatuses,
    })
  },

  loadFromEncodedPayload: async (encodedPayload) => {
    set({ step: 'previewing', recipe: null, preview: null, errors: [], errorMessage: null, ...clearedAnswers(), source: `recipe:${encodedPayload}` })
    let recipe: RecipeData
    try {
      recipe = decodeRecipePayload(encodedPayload)
    } catch (err) {
      set({
        step: 'error',
        failedAt: 'preview',
        errorMessage: err instanceof Error ? err.message : 'Failed to decode recipe payload.',
      })
      return
    }

    await runPreview(setterFor(set, get), recipe)
  },

  loadFromJson: async (recipe, options, source = 'upload') => {
    set({ step: 'previewing', preview: null, errors: [], errorMessage: null, ...clearedAnswers(), importOptions: { ...options }, source })
    await runPreview(setterFor(set, get), recipe, options)
  },

  loadFromCatalog: async (entry, options) => {
    set({ step: 'previewing', preview: null, errors: [], errorMessage: null, ...clearedAnswers(), importOptions: { ...options }, catalogEntry: entry, source: `catalog:${entry.slug}` })
    await runPreview(setterFor(set, get), buildApplyPayload(entry, catalogDefaults(entry)), options)
  },

  reviseRecipe: async (recipe) => {
    const { importOptions } = get()
    set({ revising: true, errorMessage: null })
    try {
      // The same request the load made, so an upload's preview keeps its shape.
      const response = await (Object.keys(importOptions).length > 0 ? previewRecipe(recipe, importOptions) : previewRecipe(recipe))
      set({ recipe, preview: response.preview, ...answersStillAsked(get(), response.preview), errors: [], revising: false })
      return true
    } catch (err) {
      if (err instanceof ApiRequestError && err.data?.errors) {
        set({ errors: err.data.errors as ValidationError[], errorMessage: err.message, revising: false })
      } else {
        set({ errorMessage: err instanceof Error ? err.message : 'Failed to preview recipe.', revising: false })
      }
      return false
    }
  },

  approve: async () => {
    const { recipe, importOptions, answers } = get()
    if (!recipe) return null

    set({ step: 'applying', errors: [], errorMessage: null, failedAt: null })

    try {
      // Answers ride along only when there are some, as the server writes them.
      const options: RecipeImportOptions = Object.keys(answers).length > 0 ? { ...importOptions, variableAnswers: { ...answers } } : { ...importOptions }
      const snapshot = await applyRecipe(recipe, options)
      set({ lastJobId: snapshot.jobId })
      return snapshot
    } catch (err) {
      const earlierJobId = err instanceof ApiRequestError && err.code === RECIPE_ALREADY_APPLIED ? err.data?.jobId : null
      if (typeof earlierJobId === 'string' && earlierJobId !== '') {
        try {
          const snapshot = await getRecipeImport(earlierJobId)
          set({ lastJobId: snapshot.jobId })
          return snapshot
        } catch (readErr) {
          set({
            step: 'error',
            failedAt: 'apply',
            errorMessage: readErr instanceof Error ? readErr.message : 'Failed to read the earlier import.',
          })
          return null
        }
      }

      if (err instanceof ApiRequestError && err.data?.errors) {
        const errors = err.data.errors as ValidationError[]
        if (refusesOnlyAnswers(errors)) {
          set({ step: 'ready', errors, errorMessage: err.message })
          return null
        }
        set({
          step: 'error',
          failedAt: 'apply',
          errors,
          errorMessage: err.message,
        })
      } else {
        set({
          step: 'error',
          failedAt: 'apply',
          errorMessage: err instanceof Error ? err.message : 'Failed to apply recipe',
        })
      }
      return null
    }
  },

  reset: () =>
    set({
      step: 'idle',
      recipe: null,
      preview: null,
      lastJobId: null,
      errors: [],
      errorMessage: null,
      ...clearedAnswers(),
      source: null,
    }),
}))
