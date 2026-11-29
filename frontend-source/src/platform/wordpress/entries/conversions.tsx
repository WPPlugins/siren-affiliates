import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { ConversionsListScreen, ConversionDetailScreen } from '@service/screens/conversions'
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

const DEFAULT_ROUTE = '/conversions'

/** The page's routes, kept apart from its mount so tests render the tree it renders. */
export function ConversionsRoutes() {
  return (
    <AdminPageRoutes defaultRoute={DEFAULT_ROUTE}>
      <Route path="/conversions" element={<ConversionsListScreen />} />
      <Route path="/conversions/:id" element={<ConversionDetailScreen />} />
      {/* Redirect root to list */}
      <Route index element={<ConversionsListScreen />} />
    </AdminPageRoutes>
  )
}

const container = document.getElementById('siren-conversions')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute={DEFAULT_ROUTE}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <ConversionsRoutes />
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
