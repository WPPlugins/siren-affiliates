import { lazy, StrictMode, Suspense } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route, Navigate } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import type { Tier } from '@service/contexts/platform'
import {
  UtilitiesTab,
  ExportTab,
  LogsTab,
  MainMenuScreen,
} from '@service/screens/main-menu'

// LicenseTab is lazy-loaded so its license-activation UI strings split
// into a separate chunk, and the whole thing is gated on the compile-time
// FEATURE_LICENSING define: on tiers without licensing the lazy import is
// dead code, so no license chunk (not even the null stub) is emitted and
// no "license" route or string ships in the bundle.
const LicenseTab = import.meta.env.FEATURE_LICENSING
  ? lazy(() =>
      import('@service/screens/main-menu/LicenseTab').then((m) => ({ default: m.LicenseTab }))
    )
  : () => null
import {
  ImportRecipeScreen,
  ImportsListScreen,
  ImportDetailScreen,
  RecipeBrowserScreen,
  RecipeDetailScreen,
} from '@service/screens/recipes'
import { Toaster } from '@service/components/ui'
import { WordPressRouter } from '../WordPressRouter'
import '../types'
import '@/index.css'
import '../wordpress-admin.css'

if (window.sirenConfig) {
  configureApi({
    baseUrl: window.sirenConfig.apiBase,
    nonce: window.sirenConfig.nonce,
  })
}

// Lite doesn't ship a license key, so default that tier straight to the
// Import tab — the same tab the Beacon handoff redirects to. Essentials
// defaults to License since that's the muscle memory from before the tab
// rework.
const tier = window.sirenConfig?.tier as Tier | undefined
const capabilities = window.sirenConfig?.capabilities
const defaultRoute =
  import.meta.env.FEATURE_LICENSING && (tier === 'essentials' || tier === 'pro')
    ? '/license'
    : '/import'
const fallbackRedirect = defaultRoute.replace(/^\//, '')

const container = document.getElementById('siren-main-menu')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute={defaultRoute} tier={tier} capabilities={capabilities}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route element={<MainMenuScreen />}>
              <Route index element={<Navigate to={fallbackRedirect} replace />} />
              {import.meta.env.FEATURE_LICENSING && (
                <Route path="license" element={<Suspense fallback={null}><LicenseTab /></Suspense>} />
              )}
              <Route path="import" element={<ImportRecipeScreen />} />
              <Route path="import/imports" element={<ImportsListScreen />} />
              <Route path="import/imports/:jobId" element={<ImportDetailScreen />} />
              <Route path="recipes/browse" element={<RecipeBrowserScreen />} />
              <Route path="recipes/browse/:slug" element={<RecipeDetailScreen />} />
              <Route path="export" element={<ExportTab />} />
              <Route path="utilities" element={<UtilitiesTab />} />
              <Route path="logs" element={<LogsTab />} />
              <Route path="*" element={<Navigate to={fallbackRedirect} replace />} />
            </Route>
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
