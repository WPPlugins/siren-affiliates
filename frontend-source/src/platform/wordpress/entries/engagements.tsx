import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { EngagementsListScreen, EngagementDetailScreen } from '@service/screens/engagements'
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

const container = document.getElementById('siren-engagements')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/engagements">
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/engagements" element={<EngagementsListScreen />} />
            <Route path="/engagements/:id" element={<EngagementDetailScreen />} />
            {/* Redirect root to list */}
            <Route index element={<EngagementsListScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
