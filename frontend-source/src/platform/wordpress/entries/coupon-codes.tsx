import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Routes, Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { CouponCodesScreen } from '@service/screens/coupons'
import { Toaster } from '@service/components/ui'
import { parseRecordCapabilities } from '@core/types/store-records'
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

const capabilities = {
  ...(window.sirenConfig?.capabilities ?? {}),
  records: parseRecordCapabilities(window.sirenConfig?.capabilities?.records),
}

const container = document.getElementById('siren-coupon-codes')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute="/coupon-codes" capabilities={capabilities}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <Routes>
            <Route path="/coupon-codes" element={<CouponCodesScreen />} />
            <Route index element={<CouponCodesScreen />} />
          </Routes>
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
