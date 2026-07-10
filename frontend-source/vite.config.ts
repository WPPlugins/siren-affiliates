import { defineConfig, Plugin } from 'vite'
import react from '@vitejs/plugin-react'
import path from 'path'

/**
 * Feature definitions per tier.
 * Tier names are only used here - app code uses feature flags.
 *
 * Based on backend bootstrapping:
 * - Lite: lib/LiteApplication/Initializer.php
 * - Essentials: lib/EssentialsApplication/Initializer.php
 */
const tierFeatures: Record<string, Record<string, boolean>> = {
  lite: {
    programs: true,
    collaborators: true,
    conversions: true,
    engagements: true,
    opportunities: true,
    obligations: true,
    fulfillments: true,
    transactions: true,
    programGroups: false,
    distributors: false,
    collaboratorGroups: false,
    customerOwnership: false,
    licensing: false,
  },
  essentials: {
    programs: true,
    collaborators: true,
    conversions: true,
    engagements: true,
    opportunities: true,
    obligations: true,
    fulfillments: true,
    transactions: true,
    programGroups: true,
    distributors: true,
    collaboratorGroups: false,
    customerOwnership: false,
    licensing: true,
  },
  plus: {
    programs: true,
    collaborators: true,
    conversions: true,
    engagements: true,
    opportunities: true,
    obligations: true,
    fulfillments: true,
    transactions: true,
    programGroups: true,
    distributors: true,
    collaboratorGroups: true,
    customerOwnership: true,
    licensing: false,
  },
  // Pro extends Plus — same surface area today; bumped via tier defines as
  // Pro-only features land.
  pro: {
    programs: true,
    collaborators: true,
    conversions: true,
    engagements: true,
    opportunities: true,
    obligations: true,
    fulfillments: true,
    transactions: true,
    programGroups: true,
    distributors: true,
    collaboratorGroups: true,
    customerOwnership: true,
    licensing: true,
  },
  // SaaS is the hosted offering — gets every feature.
  saas: {
    programs: true,
    collaborators: true,
    conversions: true,
    engagements: true,
    opportunities: true,
    obligations: true,
    fulfillments: true,
    transactions: true,
    programGroups: true,
    distributors: true,
    collaboratorGroups: true,
    customerOwnership: true,
    licensing: false,
  },
}

/**
 * Vite plugin that rewrites SPA fallback requests to serve saas.html
 * instead of index.html. This makes the dev server load the SaaS entry
 * point (with real auth) rather than the dev/mock entry point.
 */
function saasHtmlPlugin(): Plugin {
  return {
    name: 'saas-spa-fallback',
    configureServer(server) {
      // Pre-hook: runs BEFORE Vite's built-in SPA fallback middleware.
      // Rewrites navigation requests so Vite serves saas.html instead of index.html.
      server.middlewares.use((req, _res, next) => {
        const accept = req.headers.accept || ''
        const isNavigation = accept.includes('text/html')
        const url = req.url || ''
        const urlPath = url.split('?')[0] // Check only the path, not query params (JWTs contain dots)
        const isAsset = urlPath.includes('.') || url.startsWith('/@') || url.startsWith('/siren/')

        if (isNavigation && !isAsset) {
          req.url = '/saas.html'
        }
        next()
      })
    },
  }
}

/**
 * Generic SPA fallback plugin for non-index entry points.
 */
function spaFallbackPlugin(htmlFile: string): Plugin {
  return {
    name: `${htmlFile}-spa-fallback`,
    configureServer(server) {
      server.middlewares.use((req, _res, next) => {
        const accept = req.headers.accept || ''
        const isNavigation = accept.includes('text/html')
        const url = req.url || ''
        const urlPath = url.split('?')[0]
        const isAsset = urlPath.includes('.') || url.startsWith('/@') || url.startsWith('/siren/')

        if (isNavigation && !isAsset) {
          req.url = `/${htmlFile}`
        }
        next()
      })
    },
  }
}

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const isWordPress = mode === 'wordpress' || mode.startsWith('wordpress-')
  const isSaaS = mode === 'saas'
  const isDemo = mode === 'demo'

  // Expose the build mode to tailwind.config.ts (loaded by PostCSS in this
  // same process). WordPress builds scope Tailwind's content scan to the
  // files disclosed in the wp.org source package so the shipped CSS and a
  // rebuild from frontend-source/ are byte-identical.
  process.env.SIREN_VITE_MODE = mode

  // Determine tier from mode or environment
  // Modes: 'lite', 'essentials', 'wordpress-lite', 'wordpress-essentials'
  const tier = process.env.SIREN_TIER
    || mode.replace('wordpress-', '')
    || 'essentials' // Default to essentials for dev mode (all features)

  const features = tierFeatures[tier] || tierFeatures.essentials

  // Build feature flag definitions for Vite's define option
  const featureDefines = Object.fromEntries(
    Object.entries(features).map(([key, value]) => [
      `import.meta.env.FEATURE_${key.replace(/([A-Z])/g, '_$1').toUpperCase()}`,
      JSON.stringify(value),
    ])
  )

  const wordpressEntries: Record<string, string> = {
    // Admin screens
    'collaborators': path.resolve(__dirname, 'src/platform/wordpress/entries/collaborators.tsx'),
    'conversions': path.resolve(__dirname, 'src/platform/wordpress/entries/conversions.tsx'),
    'engagements': path.resolve(__dirname, 'src/platform/wordpress/entries/engagements.tsx'),
    'fulfillments': path.resolve(__dirname, 'src/platform/wordpress/entries/fulfillments.tsx'),
    'obligations': path.resolve(__dirname, 'src/platform/wordpress/entries/obligations.tsx'),
    'programs': path.resolve(__dirname, 'src/platform/wordpress/entries/programs.tsx'),
    'transactions': path.resolve(__dirname, 'src/platform/wordpress/entries/transactions.tsx'),
    // Collaborator dashboard screens
    'collaborator-dashboard': path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-dashboard.tsx'),
    'collaborator-rewards': path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-rewards.tsx'),
    'collaborator-performance': path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-performance.tsx'),
    'collaborator-coupons': path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-coupons.tsx'),
    'collaborator-profile': path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-profile.tsx'),
  }

  if (features.programGroups) {
    wordpressEntries['program-groups'] = path.resolve(__dirname, 'src/platform/wordpress/entries/program-groups.tsx')
  }

  if (features.distributors) {
    wordpressEntries['distributors'] = path.resolve(__dirname, 'src/platform/wordpress/entries/distributors.tsx')
  }

  if (features.collaboratorGroups) {
    wordpressEntries['collaborator-groups'] = path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-groups.tsx')
  }

  // main-menu is the tabbed parent-page SPA (Import/Export/Debug/Logs,
  // plus License on licensed tiers). Every tier that registers the
  // siren_main_menu page needs the bundle. The SPA internally hides
  // tabs the tier or user can't access, so a single bundle fits both
  // lite and essentials.
  wordpressEntries['main-menu'] = path.resolve(__dirname, 'src/platform/wordpress/entries/main-menu.tsx')

  // Lite does not ship the collaborator portal/editor surface.
  if (tier !== 'lite') {
    wordpressEntries['collaborator-portal'] = path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-portal.tsx')
    wordpressEntries['collaborator-portal-editor'] = path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-portal-editor.tsx')
  }

  const plugins = [react()]
  if (isSaaS) {
    plugins.push(saasHtmlPlugin())
  }
  if (isDemo) {
    plugins.push(spaFallbackPlugin('demo.html'))
  }

  return {
    plugins,
    define: {
      ...featureDefines,
    },
    // Proxy API requests to PHP backend in SaaS dev mode
    ...(isSaaS ? {
      server: {
        proxy: {
          '/siren/v1': {
            target: 'http://localhost:8090',
            changeOrigin: true,
          },
        },
      },
    } : {}),
    resolve: {
      alias: [
        // Tiers without licensing compile the License tab to an inert stub:
        // the real LicenseTab (and its activation UI strings) never enters
        // the bundle, the lazy-import chunk resolves to the stub, and the
        // disclosed source reproduces the shipped artifact exactly.
        ...(features.licensing ? [] : [{
          find: /^.*\/LicenseTab$/,
          replacement: path.resolve(__dirname, 'src/service/screens/main-menu/LicenseTab.stub.tsx'),
        }]),
        { find: '@', replacement: path.resolve(__dirname, './src') },
        { find: '@core', replacement: path.resolve(__dirname, './src/core') },
        { find: '@service', replacement: path.resolve(__dirname, './src/service') },
        { find: '@platform', replacement: path.resolve(__dirname, './src/platform') },
      ],
    },
    // For WordPress builds, use relative base so assets resolve correctly
    // from wherever the plugin is installed
    base: isWordPress ? './' : '/',
    build: isWordPress ? {
      // Output to tier-specific directory (e.g., dist/wordpress-lite, dist/wordpress-essentials)
      outDir: `dist/wordpress-${tier}`,
      cssCodeSplit: true,
      rollupOptions: {
        input: wordpressEntries,
        output: {
          entryFileNames: '[name].js',
          chunkFileNames: 'shared/[name]-[hash].js',
          assetFileNames: (assetInfo) => {
            if (assetInfo.name?.endsWith('.css')) {
              // Try to name CSS files after their entry point
              return '[name][extname]'
            }
            return 'assets/[name]-[hash][extname]'
          },
        },
      },
    } : isDemo ? {
      outDir: 'dist/demo',
      rollupOptions: {
        input: {
          'index': path.resolve(__dirname, 'demo.html'),
        },
      },
    } : isSaaS ? {
      outDir: 'dist/saas',
      rollupOptions: {
        input: {
          'index': path.resolve(__dirname, 'saas.html'),
        },
      },
    } : {
      outDir: 'dist/dev',
    },
  }
})
