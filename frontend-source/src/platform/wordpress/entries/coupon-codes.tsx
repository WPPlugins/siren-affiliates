import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { Route } from 'react-router-dom'
import { configureApi } from '@service/api/client'
import { CouponCodesScreen } from '@service/screens/coupons'
import { Toaster } from '@service/components/ui'
import { parseRecordCapabilities } from '@core/types/store-records'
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

const capabilities = {
  ...(window.sirenConfig?.capabilities ?? {}),
  records: parseRecordCapabilities(window.sirenConfig?.capabilities?.records),
}

const DEFAULT_ROUTE = '/coupon-codes'

/** The page's routes, kept apart from its mount so tests render the tree it renders. */
export function CouponCodesRoutes() {
  return (
    <AdminPageRoutes defaultRoute={DEFAULT_ROUTE}>
      <Route path="/coupon-codes" element={<CouponCodesScreen />} />
      <Route index element={<CouponCodesScreen />} />
    </AdminPageRoutes>
  )
}

const container = document.getElementById('siren-coupon-codes')
if (container) {
  createRoot(container).render(
    <StrictMode>
      <WordPressRouter defaultRoute={DEFAULT_ROUTE} capabilities={capabilities}>
        <Toaster position="top-right" richColors />
        <div className="p-4">
          <CouponCodesRoutes />
        </div>
      </WordPressRouter>
    </StrictMode>
  )
}
