import type { Config } from 'tailwindcss'
import fs from 'fs'
import path from 'path'

// The Lite (wp.org) build scopes the content scan to the files disclosed in
// the wp.org source package (frontend-source/), so the shipped CSS is
// byte-identical to a rebuild from the disclosed source. The negations
// MUST mirror `frontendSourceExcludePaths` in bin/build.php (lite tier);
// drift is caught by the source-disclosure rebuild check in the
// wporg-review-sim Phase 1 gates. SIREN_VITE_MODE is set by vite.config.ts.
//
// Only wordpress-lite may use this trimmed scan. Paid WordPress builds ship
// the excluded surfaces (collaborator portal, distributors, program groups,
// webhooks, API keys), so trimming them from the scan drops every Tailwind
// utility used exclusively by those screens — the 3.4 collaborator-portal
// layout collapse (content clipped behind the sidebar) was exactly that.
const isLiteWordPressBuild = (process.env.SIREN_VITE_MODE ?? '') === 'wordpress-lite'

// The paid source lite-paid-sources.json lists, which bin/build.php strips
// from the source package the same way.
const litePaidSources: { dropped: string[], stubbed: string[], replaced: Record<string, string> } = JSON.parse(
  fs.readFileSync(path.resolve(__dirname, 'lite-paid-sources.json'), 'utf8')
)

const liteWordPressContent = [
  './index.html',
  './src/**/*.{js,ts,jsx,tsx}',
  '!./src/platform/dev/**',
  '!./src/platform/demo/**',
  '!./src/platform/saas/**',
  '!./src/platform/wordpress/entries/collaborator-portal-editor.tsx',
  '!./src/platform/wordpress/entries/collaborator-portal.tsx',
  '!./src/platform/wordpress/entries/distributors.tsx',
  '!./src/platform/wordpress/entries/program-groups.tsx',
  '!./src/service/api/settings.ts',
  '!./src/service/components/collaborator-portal/**',
  '!./src/service/screens/distributors/**',
  '!./src/service/screens/api-keys/**',
  '!./src/service/screens/main-menu/LicenseTab.tsx',
  '!./src/service/screens/program-groups/**',
  '!./src/service/screens/webhooks/**',
  '!./src/service/stores/api-keys.ts',
  '!./src/service/stores/webhooks.ts',
  '!./src/test-setup.ts',
  '!./src/**/*.test.ts',
  '!./src/**/*.test.tsx',
  ...[...litePaidSources.dropped, ...litePaidSources.stubbed, ...Object.keys(litePaidSources.replaced)].map((file) =>
    /\.[a-z]+$/.test(file) ? `!./${file}` : `!./${file}/**`
  ),
]

const config: Config = {
  darkMode: ['class'],
  content: isLiteWordPressBuild
    ? liteWordPressContent
    : [
        './index.html',
        './src/**/*.{js,ts,jsx,tsx}',
      ],
  theme: {
    extend: {
      colors: {
        border: 'hsl(var(--border))',
        input: 'hsl(var(--input))',
        ring: 'hsl(var(--ring))',
        background: 'hsl(var(--background))',
        foreground: 'hsl(var(--foreground))',
        primary: {
          DEFAULT: 'hsl(var(--primary))',
          foreground: 'hsl(var(--primary-foreground))',
        },
        badge: {
          DEFAULT: 'hsl(var(--badge))',
          foreground: 'hsl(var(--badge-foreground))',
        },
        secondary: {
          DEFAULT: 'hsl(var(--secondary))',
          foreground: 'hsl(var(--secondary-foreground))',
        },
        destructive: {
          DEFAULT: 'hsl(var(--destructive))',
          foreground: 'hsl(var(--destructive-foreground))',
        },
        muted: {
          DEFAULT: 'hsl(var(--muted))',
          foreground: 'hsl(var(--muted-foreground))',
        },
        accent: {
          DEFAULT: 'hsl(var(--accent))',
          foreground: 'hsl(var(--accent-foreground))',
        },
        popover: {
          DEFAULT: 'hsl(var(--popover))',
          foreground: 'hsl(var(--popover-foreground))',
        },
        card: {
          DEFAULT: 'hsl(var(--card))',
          foreground: 'hsl(var(--card-foreground))',
        },
      },
      borderRadius: {
        lg: 'var(--radius)',
        md: 'calc(var(--radius) - 2px)',
        sm: 'calc(var(--radius) - 4px)',
      },
      animation: {
        'flow-down': 'flow-down 1.5s linear infinite',
        'glow': 'glow 1s ease-out',
      },
      keyframes: {
        'flow-down': {
          '0%': { strokeDashoffset: '12' },
          '100%': { strokeDashoffset: '0' },
        },
        'glow': {
          '0%': { boxShadow: '0 0 0 0 hsl(var(--primary) / 0.7)' },
          '50%': { boxShadow: '0 0 20px 4px hsl(var(--primary) / 0.5)' },
          '100%': { boxShadow: '0 0 0 0 hsl(var(--primary) / 0)' },
        },
      },
    },
  },
  plugins: [],
}

export default config
