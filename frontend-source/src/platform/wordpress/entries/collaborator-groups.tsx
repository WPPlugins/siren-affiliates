import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import {
  CollaboratorGroupsListScreen,
  CollaboratorGroupsEditScreen,
  CollaboratorGroupViewScreen,
} from '@service/screens/collaborator-groups'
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

const container = document.getElementById('siren-collaborator-groups')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/collaborator-groups">
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/collaborator-groups" element={<CollaboratorGroupsListScreen />} />
            <Route path="/collaborator-groups/new" element={<CollaboratorGroupsEditScreen />} />
            <Route path="/collaborator-groups/:id" element={<CollaboratorGroupsEditScreen />} />
            <Route path="/collaborator-groups/:id/view" element={<CollaboratorGroupViewScreen />} />
            <Route index element={<CollaboratorGroupsListScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
