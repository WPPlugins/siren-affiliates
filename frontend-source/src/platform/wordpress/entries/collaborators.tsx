import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { CollaboratorsListScreen, CollaboratorsEditScreen, CollaboratorViewScreen } from '@service/screens/collaborators'
import { CollaboratorImportScreen } from '@service/screens/collaborators/import'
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

const container = document.getElementById('siren-collaborators')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/collaborators">
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/collaborators" element={<CollaboratorsListScreen />} />
            <Route path="/collaborators/new" element={<CollaboratorsEditScreen />} />
            <Route path="/collaborators/import" element={<CollaboratorImportScreen />} />
            <Route path="/collaborators/:id" element={<CollaboratorViewScreen />} />
            <Route path="/collaborators/:id/view" element={<CollaboratorViewScreen />} />
            <Route path="/collaborators/:id/edit" element={<CollaboratorsEditScreen />} />
            {/* Redirect root to list */}
            <Route index element={<CollaboratorsListScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
