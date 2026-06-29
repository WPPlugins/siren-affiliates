import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { TransactionsListScreen, TransactionDetailScreen, TransactionEditScreen } from '@service/screens/transactions'
import { Toaster } from '@service/components/ui'
import { WordPressRouter } from '../WordPressRouter'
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

const container = document.getElementById('siren-transactions')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/transactions">
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/transactions" element={<TransactionsListScreen />} />
            <Route path="/transactions/new" element={<TransactionEditScreen />} />
            <Route path="/transactions/:id" element={<TransactionDetailScreen />} />
            <Route path="/transactions/:id/edit" element={<TransactionEditScreen />} />
            {/* Redirect root to list */}
            <Route index element={<TransactionsListScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
