import type { ReactNode } from 'react'
import { Routes, Route } from 'react-router-dom'
import { UtilitiesTab, ExportTab, LogsTab, MainMenuScreen } from '@service/screens/main-menu'
import {
  ImportRecipeScreen,
  ImportsListScreen,
  ImportDetailScreen,
  RecipeBrowserScreen,
  RecipeDetailScreen,
} from '@service/screens/recipes'
import { RouteFallback, UnavailableRouteLine } from '../UnavailableRoute'

export interface MainMenuRoutesProps {
  /** Where the screen opens. See mainMenuLayout. */
  defaultRoute: string
  /** Whether the tabs that write the store's own records show. */
  localRecords: boolean
  /** Whether only the Siren Cloud tab shows. */
  connectOnly: boolean
  /** The line above the tabs, if any. */
  notice?: ReactNode
  /** The License tab, on the editions that license. */
  license?: ReactNode
  /** The connector's plan block, in Utilities. */
  cloudPlanBlock?: ReactNode
  /** The Siren Cloud tab. */
  sirenCloud: ReactNode
}

/**
 * The Siren screen's routes on WordPress: its tabs under one layout, its
 * own address and any route it doesn't serve sent to the first tab, the
 * second with one line that the page isn't available here. Kept
 * apart from the entry so tests render the tree the screen renders.
 */
export function MainMenuRoutes({ defaultRoute, localRecords, connectOnly, notice, license, cloudPlanBlock, sirenCloud }: MainMenuRoutesProps) {
  return (
    <Routes>
      <Route
        element={
          <MainMenuScreen
            notice={<>{notice}<UnavailableRouteLine /></>}
            hideLocalRecordTabs={!localRecords}
            connectOnly={connectOnly}
          />
        }
      >
        <Route index element={<RouteFallback defaultRoute={defaultRoute} />} />
        {license !== undefined && <Route path="license" element={license} />}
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
        <Route path="siren-cloud" element={sirenCloud} />
        <Route path="*" element={<RouteFallback defaultRoute={defaultRoute} unavailable />} />
      </Route>
    </Routes>
  )
}
