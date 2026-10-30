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
  SirenCloudCallToAction,
  SirenCloudFeaturesGained,
  SirenCloudFeaturesKept,
} from '@service/screens/main-menu'
// Connected mode, which only the Siren Cloud connector builds. The editions'
// feature flags drop every path that uses these, so no edition ships them,
// and the free plugin's source package compiles them to stand-ins.
import { SirenCloudTab } from '@service/screens/main-menu/SirenCloudTab'
import { ConnectOnlyNotice, ManagedInCloudBanner } from '@service/screens/main-menu/ManagedInCloudBanner'
import { CloudPlanCard } from '@service/screens/main-menu/CloudPlanCard'
import { mainMenuLayout, showsCloudPlanBlock } from './mainMenuLayout'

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
const licensedTier = Boolean(import.meta.env.FEATURE_LICENSING) && (tier === 'essentials' || tier === 'pro')

// The Siren Cloud connector says how much of the admin it shows: only the
// Siren Cloud tab until it connects, then the doorway, which keeps this screen
// for troubleshooting without the tabs that write the store's own records. The
// editions never connect, so they read none of it.
const connectedSite = import.meta.env.FEATURE_MOVE_TO_CLOUD ? window.sirenConfig?.connectedSite : undefined
const isDoorway = connectedSite?.adminScope
  ? connectedSite.adminScope === 'doorway'
  : Boolean(connectedSite && (connectedSite.forwarding || connectedSite.cutOver))
const managedInCloud =
  connectedSite && isDoorway
    ? {
        dashboardUrl: connectedSite.dashboardUrl,
        connected: connectedSite.connected,
        cloudDisconnected: connectedSite.cloudDisconnected === true,
        cutOver: connectedSite.cutOver === true,
      }
    : undefined
// Where the screen opens, and which tabs it shows. See mainMenuLayout.
const { defaultRoute, localRecords, connectOnly } = mainMenuLayout({
  connector: Boolean(import.meta.env.FEATURE_MOVE_TO_CLOUD),
  adminScope: connectedSite?.adminScope,
  managedInCloud: Boolean(managedInCloud),
  licensedTier,
})
// The connector's plan block, in Utilities. Editions never show it.
const cloudPlanBlock = showsCloudPlanBlock({
  connector: Boolean(import.meta.env.FEATURE_MOVE_TO_CLOUD),
  connected: connectedSite?.connected === true,
})
  ? <CloudPlanCard />
  : undefined
const fallbackRedirect = defaultRoute.replace(/^\//, '')

// An edition's Siren Cloud screen explains Siren Cloud and links to it. Lite
// lists what every Siren Cloud plan adds, and a paid edition says which plans
// carry its own features. The flags pick one at build time.
const sirenCloud = window.sirenConfig?.sirenCloud
const sirenCloudScreen = import.meta.env.FEATURE_MOVE_TO_CLOUD ? (
  <SirenCloudTab />
) : (
  <SirenCloudCallToAction
    features={
      !import.meta.env.FEATURE_PROGRAM_GROUPS ? (
        <SirenCloudFeaturesGained />
      ) : (
        <SirenCloudFeaturesKept
          edition={!import.meta.env.FEATURE_COLLABORATOR_GROUPS ? 'essentials' : tier === 'pro' ? 'pro' : 'plus'}
        />
      )
    }
    signInUrl={sirenCloud?.signInUrl}
    signUpUrl={sirenCloud?.signUpUrl}
  />
)

const container = document.getElementById('siren-main-menu')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute={defaultRoute} tier={tier} capabilities={capabilities}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route
              element={
                <MainMenuScreen
                  notice={
                    connectOnly ? (
                      <ConnectOnlyNotice />
                    ) : managedInCloud ? (
                      <ManagedInCloudBanner managedInCloud={managedInCloud} />
                    ) : undefined
                  }
                  hideLocalRecordTabs={!localRecords}
                  connectOnly={connectOnly}
                />
              }
            >
              <Route index element={<Navigate to={fallbackRedirect} replace />} />
              {import.meta.env.FEATURE_LICENSING && (
                <Route path="license" element={<Suspense fallback={null}><LicenseTab /></Suspense>} />
              )}
              {localRecords && (
                <>
                  <Route path="import" element={<ImportRecipeScreen />} />
                  <Route path="import/imports" element={<ImportsListScreen />} />
                  <Route path="import/imports/:jobId" element={<ImportDetailScreen />} />
                  <Route path="recipes/browse" element={<RecipeBrowserScreen />} />
                  <Route path="recipes/browse/:slug" element={<RecipeDetailScreen />} />
                  <Route path="export" element={<ExportTab />} />
                </>
              )}
              {!connectOnly && <Route path="utilities" element={<UtilitiesTab connectorBlock={cloudPlanBlock} />} />}
              {!connectOnly && <Route path="logs" element={<LogsTab />} />}
              <Route path="siren-cloud" element={sirenCloudScreen} />
              <Route path="*" element={<Navigate to={fallbackRedirect} replace />} />
            </Route>
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
