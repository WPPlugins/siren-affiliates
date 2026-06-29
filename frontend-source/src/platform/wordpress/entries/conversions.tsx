import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { ConversionsListScreen, ConversionDetailScreen } from '@service/screens/conversions'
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

const container = document.getElementById('siren-conversions')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/conversions">
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/conversions" element={<ConversionsListScreen />} />
            <Route path="/conversions/:id" element={<ConversionDetailScreen />} />
            {/* Redirect root to list */}
            <Route index element={<ConversionsListScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
