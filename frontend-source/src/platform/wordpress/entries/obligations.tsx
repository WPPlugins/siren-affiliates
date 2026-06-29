import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { ObligationsListScreen, ObligationDetailScreen } from '@service/screens/obligations'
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

const container = document.getElementById('siren-obligations')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/obligations">
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/obligations" element={<ObligationsListScreen />} />
            <Route path="/obligations/:id" element={<ObligationDetailScreen />} />
            {/* Redirect root to list */}
            <Route index element={<ObligationsListScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
