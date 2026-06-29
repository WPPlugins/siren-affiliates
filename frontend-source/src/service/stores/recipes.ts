import { create } from 'zustand'
import {
  previewRecipe,
  applyRecipe,
  type RecipeData,
  type PreviewResult,
  type ImportJobSnapshot,
  type ValidationError,
} from '@service/api/recipes'
import { ApiRequestError } from '@service/api/client'

type RecipeImportStep = 'idle' | 'previewing' | 'ready' | 'applying' | 'error'

interface RecipeImportState {
  step: RecipeImportStep
  recipe: RecipeData | null
  preview: PreviewResult['preview'] | null
  lastJobId: string | null
  errors: ValidationError[]
  errorMessage: string | null

  loadFromEncodedPayload: (encodedPayload: string) => Promise<void>
  loadFromJson: (recipe: RecipeData) => Promise<void>
  /**
   * Dispatch the apply task and return the created job snapshot. The caller
   * (typically the screen component) is expected to navigate to the detail
   * screen, which handles polling. The store only tracks the latest jobId
   * so successive reloads inside the upload flow don't lose it.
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

type StoreSetter = (partial: Partial<RecipeImportState>) => void

async function runPreview(set: StoreSetter, recipe: RecipeData): Promise<void> {
  set({ recipe })
  try {
    const response = await previewRecipe(recipe)
    set({ preview: response.preview, step: 'ready' })
  } catch (err) {
    if (err instanceof ApiRequestError && err.data?.errors) {
      set({
        step: 'error',
        errors: err.data.errors as ValidationError[],
        errorMessage: err.message,
      })
    } else {
      set({
        step: 'error',
        errorMessage: err instanceof Error ? err.message : 'Failed to preview recipe.',
      })
    }
  }
}

export const useRecipeImportStore = create<RecipeImportState>((set, get) => ({
  step: 'idle',
  recipe: null,
  preview: null,
  lastJobId: null,
  errors: [],
  errorMessage: null,

  loadFromEncodedPayload: async (encodedPayload) => {
    set({ step: 'previewing', errors: [], errorMessage: null })
    let recipe: RecipeData
    try {
      recipe = decodeRecipePayload(encodedPayload)
    } catch (err) {
      set({
        step: 'error',
        errorMessage: err instanceof Error ? err.message : 'Failed to decode recipe payload.',
      })
      return
    }

    await runPreview(set, recipe)
  },

  loadFromJson: async (recipe) => {
    set({ step: 'previewing', errors: [], errorMessage: null })
    await runPreview(set, recipe)
  },

  approve: async () => {
    const { recipe } = get()
    if (!recipe) return null

    set({ step: 'applying', errors: [], errorMessage: null })

    try {
      const snapshot = await applyRecipe(recipe)
      set({ lastJobId: snapshot.jobId })
      return snapshot
    } catch (err) {
      if (err instanceof ApiRequestError && err.data?.errors) {
        set({
          step: 'error',
          errors: err.data.errors as ValidationError[],
          errorMessage: err.message,
        })
      } else {
        set({
          step: 'error',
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
    }),
}))
