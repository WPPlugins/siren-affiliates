import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { CustomersListScreen, CustomerViewScreen } from '@service/screens/customers'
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

const DEFAULT_ROUTE = '/customers'

/** The page's routes, kept apart from its mount so tests render the tree it renders. */
export function CustomersRoutes() {
  return (
    <AdminPageRoutes defaultRoute={DEFAULT_ROUTE}>
      <Route path="/customers" element={<CustomersListScreen />} />
      <Route path="/customers/:id" element={<CustomerViewScreen />} />
      <Route index element={<CustomersListScreen />} />
    </AdminPageRoutes>
  )
}

const container = document.getElementById('siren-customers')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute={DEFAULT_ROUTE} capabilities={window.sirenConfig?.capabilities}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <CustomersRoutes />
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
