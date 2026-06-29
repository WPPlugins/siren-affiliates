import { StrictMode, useEffect } from 'react'
import { createRoot } from 'react-dom/client'
import { configureApi } from '@service/api/client'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'
import { CollaboratorPerformanceScreen } from '@service/screens/collaborator-dashboard'
import { Toaster } from '@service/components/ui'
import { WordPressTranslationProvider } from '../WordPressTranslationProvider'
import { isCollaboratorConfig } from '../types'
import '@/index.css'
import '../wordpress-admin.css'

// Configure API from WordPress-provided config
if (window.sirenConfig) {
  configureApi({
    baseUrl: window.sirenConfig.apiBase,
    nonce: window.sirenConfig.nonce,
  })
}

/**
 * Wrapper component that initializes the store with config from WordPress.
 */
function AppWrapper() {
  const initialize = useCollaboratorDashboardStore((state) => state.initialize)

  useEffect(() => {
    const config = window.sirenConfig
    if (isCollaboratorConfig(config)) {
      initialize(config.collaboratorId, {
        trackingId: config.trackingId || '',
        urlReference: config.urlReference || 'ref',
        baseUrl: config.baseUrl || '',
      })
    }
  }, [initialize])

  return (
    <div className="p-4">
      <CollaboratorPerformanceScreen />
    </div>
  )
}

const container = document.getElementById('siren-collaborator-performance')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressTranslationProvider>
        <Toaster position="top-right" richColors />
        <AppWrapper />
      </WordPressTranslationProvider>
    </StrictMode>
  )
}
