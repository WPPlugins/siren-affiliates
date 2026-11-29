import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { TransactionsListScreen, TransactionDetailScreen, TransactionEditScreen } from '@service/screens/transactions'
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

const DEFAULT_ROUTE = '/transactions'

/** The page's routes, kept apart from its mount so tests render the tree it renders. */
export function TransactionsRoutes() {
  return (
    <AdminPageRoutes defaultRoute={DEFAULT_ROUTE}>
      <Route path="/transactions" element={<TransactionsListScreen />} />
      <Route path="/transactions/new" element={<TransactionEditScreen />} />
      <Route path="/transactions/:id" element={<TransactionDetailScreen />} />
      <Route path="/transactions/:id/edit" element={<TransactionEditScreen />} />
      {/* Redirect root to list */}
      <Route index element={<TransactionsListScreen />} />
    </AdminPageRoutes>
  )
}

const container = document.getElementById('siren-transactions')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute={DEFAULT_ROUTE}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <TransactionsRoutes />
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
