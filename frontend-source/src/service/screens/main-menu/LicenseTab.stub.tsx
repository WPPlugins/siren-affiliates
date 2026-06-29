/**
 * Compile-time stand-in for the License tab on tiers without licensing.
 *
 * Tiers whose `licensing` feature flag is false (see tierFeatures in
 * vite.config.ts) alias every `…/LicenseTab` import to this module, so the
 * unlicensed bundles never compile the real tab: no license-activation UI
 * strings in the artifact, and the lazy-import chunk that ships is this
 * inert stub — the disclosed source rebuilds the bundle byte-for-byte.
 * The real implementation lives in ./LicenseTab.tsx.
 */
export function LicenseTab() {
  return null
}
