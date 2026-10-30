import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { CustomersListScreen, CustomerViewScreen } from '@service/screens/customers'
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

const container = document.getElementById('siren-customers')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/customers" capabilities={window.sirenConfig?.capabilities}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/customers" element={<CustomersListScreen />} />
            <Route path="/customers/:id" element={<CustomerViewScreen />} />
            <Route index element={<CustomersListScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
