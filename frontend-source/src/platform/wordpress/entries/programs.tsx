import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { ProgramsListScreen, ProgramViewScreen, ProgramCreateWizard, ProgramEditRoute } from '@service/screens/programs'
import { RecipeBrowserScreen, RecipeDetailScreen, ImportDetailScreen, ImportRecipeScreen } from '@service/screens/recipes'
import { Toaster } from '@service/components/ui'
import { WordPressRouter } from '../WordPressRouter'
import { AdminPageRoutes } from '../AdminPageRoutes'
import '../types' // Global Window interface augmentation
import '@/index.css'
import '../wordpress-admin.css'

// Configure API from WordPress-provided config
if (window.sirenConfig) {
  configureApi({
    baseUrl: window.sirenConfig.apiBase,
    nonce: window.sirenConfig.nonce,
  })
}

const DEFAULT_ROUTE = '/programs'

/** The page's routes, kept apart from its mount so tests render the tree it renders. */
export function ProgramsRoutes() {
  return (
    <AdminPageRoutes defaultRoute={DEFAULT_ROUTE}>
      <Route path="/programs" element={<ProgramsListScreen />} />
      <Route path="/programs/new" element={<ProgramCreateWizard />} />
      <Route path="/programs/:id" element={<ProgramEditRoute />} />
      <Route path="/programs/:id/setup" element={<ProgramCreateWizard />} />
      <Route path="/programs/:id/view" element={<ProgramViewScreen />} />
      {/* Recipe browser lives in this mount so the cold start and
          "Browse recipes" button can navigate to it client-side. */}
      <Route path="/recipes/browse" element={<RecipeBrowserScreen />} />
      <Route path="/recipes/browse/:slug" element={<RecipeDetailScreen />} />
      {/* "Use this recipe" opens the import wizard at /import?catalog=<slug>,
          and the import it applies shows its progress here, so the
          merchant isn't bounced to a missing route. */}
      <Route path="/import" element={<ImportRecipeScreen />} />
      <Route path="/import/imports/:jobId" element={<ImportDetailScreen />} />
      {/* Redirect root to programs list */}
      <Route index element={<ProgramsListScreen />} />
    </AdminPageRoutes>
  )
}

const container = document.getElementById('siren-programs')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute={DEFAULT_ROUTE} capabilities={window.sirenConfig?.capabilities}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <ProgramsRoutes />
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
