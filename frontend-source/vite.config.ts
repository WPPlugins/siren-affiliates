import { defineConfig, Plugin } from 'vite'
import react from '@vitejs/plugin-react'
import path from 'path'
import tailwindcss from 'tailwindcss'
import autoprefixer from 'autoprefixer'
import fs from 'fs'

/**
 * Feature definitions per tier.
 * Tier names are only used here - app code uses feature flags.
 *
 * Based on backend bootstrapping:
 * - Lite: lib/LiteApplication/Initializer.php
 * - Essentials: lib/EssentialsApplication/Initializer.php
 *
 * A flag that is false compiles its API client to a stand-in
 * (src/service/api/unshipped.ts), so an edition never ships the route paths
 * of a domain its plugin does not ship. Store credit, custom currencies and
 * automatic payouts are Essentials. Collaborator groups, customer filters,
 * Stripe and PayPal payouts are Plus.
 *
 * customerFiltersPrompt shows the Plus upgrade prompt in place of the
 * customer filters card. The free plugin shows no paid prompts there.
 * customerOwnershipPrompt does the same for the controls that link a
 * customer to a collaborator for life.
 *
 * eventUpgradePrompt links an event a higher edition holds to the pricing page.
 * The free plugin says which edition has the event, with no link.
 * recipeUpgradePrompt does the same for a recipe the server refuses for its
 * plan: the free plugin names the plan in words, since its build compiles the
 * plan upgrade notice to a stand-in. eventIngestion
 * carries the code samples for sending events, on the two editions that take them.
 *
 * moveToCloud is the Siren Cloud connector's move to Siren Cloud, which runs
 * as one job and replaces the manual migrate-and-switch steps in Connection
 * settings.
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
    customCurrencies: false,
    autofulfillers: false,
    customerOwnership: false,
    customerOwnershipPrompt: false,
    stripeConnect: false,
    paypalPayouts: false,
    storeCredit: false,
    customerFilters: false,
    customerFiltersPrompt: false,
    licensing: false,
    eventUpgradePrompt: false,
    recipeUpgradePrompt: false,
    eventIngestion: false,
    moveToCloud: false,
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
    customCurrencies: true,
    autofulfillers: true,
    customerOwnership: false,
    customerOwnershipPrompt: true,
    stripeConnect: false,
    paypalPayouts: false,
    storeCredit: true,
    customerFilters: false,
    customerFiltersPrompt: true,
    licensing: true,
    eventUpgradePrompt: true,
    recipeUpgradePrompt: true,
    eventIngestion: false,
    moveToCloud: false,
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
    customCurrencies: true,
    autofulfillers: true,
    customerOwnership: true,
    customerOwnershipPrompt: true,
    stripeConnect: true,
    paypalPayouts: true,
    storeCredit: true,
    customerFilters: true,
    customerFiltersPrompt: true,
    licensing: false,
    eventUpgradePrompt: true,
    recipeUpgradePrompt: true,
    eventIngestion: false,
    moveToCloud: false,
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
    customCurrencies: true,
    autofulfillers: true,
    customerOwnership: true,
    customerOwnershipPrompt: true,
    stripeConnect: true,
    paypalPayouts: true,
    storeCredit: true,
    customerFilters: true,
    customerFiltersPrompt: true,
    licensing: true,
    eventUpgradePrompt: true,
    recipeUpgradePrompt: true,
    eventIngestion: true,
    moveToCloud: false,
  },
  // The Siren Cloud connector knows every edition's concepts, as Cloud
  // serves them, and has no license: it updates with its Cloud connection.
  connector: {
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
    customCurrencies: true,
    autofulfillers: true,
    customerOwnership: true,
    customerOwnershipPrompt: true,
    stripeConnect: true,
    paypalPayouts: true,
    storeCredit: true,
    customerFilters: true,
    customerFiltersPrompt: true,
    licensing: false,
    eventUpgradePrompt: false,
    recipeUpgradePrompt: true,
    eventIngestion: false,
    moveToCloud: true,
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
    customCurrencies: true,
    autofulfillers: true,
    customerOwnership: true,
    customerOwnershipPrompt: true,
    stripeConnect: true,
    paypalPayouts: true,
    storeCredit: true,
    customerFilters: true,
    customerFiltersPrompt: true,
    licensing: false,
    eventUpgradePrompt: true,
    recipeUpgradePrompt: true,
    eventIngestion: true,
    moveToCloud: false,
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

/**
 * Paid source the free plugin's source package leaves out. See
 * lite-paid-sources.json.
 */
const litePaidSources: { dropped: string[], stubbed: string[], replaced: Record<string, string> } = JSON.parse(
  fs.readFileSync(path.resolve(__dirname, 'lite-paid-sources.json'), 'utf8')
)

/**
 * Compiles each listed module to a stand-in for the wordpress-lite build.
 *
 * Lite code imports these paid modules only on paths its feature flags turn
 * off, so none of their code reaches the bundle. The stand-in lets the
 * free plugin's source package leave the real files out and still rebuild
 * the shipped JavaScript byte for byte. Each stand-in is an
 * {@link unshipped} object whose properties answer every named import, and
 * a call to one fails as loudly as a missing route.
 *
 * A replaced module is a paid store whose hook Lite screens do call. It
 * compiles to the inert store file named for it instead, which holds and
 * loads nothing.
 */
function unshippedModules(files: string[], replacements: Record<string, string>): Plugin {
  const src = path.resolve(__dirname, 'src')
  const aliases: Array<[string, string]> = [
    ['@core/', path.join(src, 'core/')],
    ['@service/', path.join(src, 'service/')],
    ['@platform/', path.join(src, 'platform/')],
    ['@/', `${src}/`],
  ]
  const stubbed = new Map(files.map((file) => [path.resolve(__dirname, file).replace(/\.tsx?$/, ''), file]))
  const replaced = new Map(Object.entries(replacements).map(([file, standIn]) => [
    path.resolve(__dirname, file).replace(/\.tsx?$/, ''),
    path.resolve(__dirname, standIn),
  ]))
  const prefix = '\0unshipped:'

  return {
    name: 'siren-unshipped-modules',
    enforce: 'pre',
    resolveId(source, importer) {
      // Vite's own alias step runs first and may already have made an
      // aliased path absolute.
      const alias = aliases.find(([from]) => source.startsWith(from))
      const target = alias
        ? alias[1] + source.slice(alias[0].length)
        : path.isAbsolute(source) ? source
        : source.startsWith('.') && importer ? path.resolve(path.dirname(importer), source) : null
      const module = target?.replace(/\.tsx?$/, '')
      const file = module ? stubbed.get(module) : undefined

      return file ? prefix + file : (module && replaced.get(module)) || null
    },
    load(id) {
      if (!id.startsWith(prefix)) return null

      return {
        code: `import { unshipped } from ${JSON.stringify(path.join(src, 'service/api/unshipped.ts'))}\n`
          + `export default /* @__PURE__ */ unshipped(${JSON.stringify(id.slice(prefix.length))})\n`,
        syntheticNamedExports: true,
      }
    },
  }
}

// https://vite.dev/config/
export default defineConfig(({ mode, command }) => {
  const isWordPress = mode === 'wordpress' || mode.startsWith('wordpress-')
  // The sandbox edition is the SaaS bundle plus the sandbox screens. Every
  // other mode compiles __SIREN_SANDBOX__ to false, so those screens are left
  // out of the bundle entirely (see src/platform/saas/sandbox/).
  const isSandbox = mode === 'sandbox'
  const isSaaS = mode === 'saas' || isSandbox
  const isDemo = mode === 'demo'
  const isBuild = command === 'build'

  // Expose the build mode to tailwind.config.ts (loaded by PostCSS in this
  // same process). WordPress builds scope Tailwind's content scan to the
  // files disclosed in the wp.org source package so the shipped CSS and a
  // rebuild from frontend-source/ are byte-identical.
  process.env.SIREN_VITE_MODE = mode

  // Determine tier from mode or environment
  // Modes: 'lite', 'essentials', 'wordpress-lite', 'wordpress-essentials'
  const tier = process.env.SIREN_TIER
    || (isSandbox ? 'saas' : mode.replace('wordpress-', ''))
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
    'customers': path.resolve(__dirname, 'src/platform/wordpress/entries/customers.tsx'),
    'engagements': path.resolve(__dirname, 'src/platform/wordpress/entries/engagements.tsx'),
    'events': path.resolve(__dirname, 'src/platform/wordpress/entries/events.tsx'),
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

  // The Coupon codes page belongs to a site that keeps its own coupons. A
  // site connected to Siren Cloud manages them in Cloud.
  if (tier !== 'connector') {
    wordpressEntries['coupon-codes'] = path.resolve(__dirname, 'src/platform/wordpress/entries/coupon-codes.tsx')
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
  if (mode === 'wordpress-lite') {
    plugins.unshift(unshippedModules(litePaidSources.stubbed, litePaidSources.replaced))
  }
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
      __SIREN_SANDBOX__: JSON.stringify(isSandbox),
    },
    // Proxy API requests to PHP backend in SaaS dev mode
    ...(isSaaS ? {
      server: {
        // Playwright writes traces and reports under frontend/ while the
        // saas-ui specs run against this server. Watching them made Vite
        // reload every open page mid-test and failed unrelated specs.
        watch: {
          ignored: ['**/test-results*/**', '**/playwright-report*/**'],
        },
        proxy: {
          '/siren/v1': {
            // CI points the app at the API server its SaaS job starts, on a
            // port it picks, so the saas-ui browser specs can run there.
            target: process.env.SAAS_API_TARGET ?? 'http://localhost:8090',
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
    // Explicit PostCSS plugins rather than postcss.config.js discovery: the
    // Docker/node-20 image build silently failed to load the config file and
    // shipped raw @tailwind directives to production (a 3.6 kB stylesheet
    // instead of ~54 kB — the whole app unstyled). Configured here, the CSS
    // pipeline is part of the build definition and cannot be lost in transit.
    css: {
      postcss: {
        plugins: [tailwindcss(), autoprefixer()],
      },
    },
    // WordPress: relative base so assets resolve from the plugin install path.
    // SaaS production: /app/ matches the Dockerfile deploy path
    //   (dist/saas/ → /var/www/html/saas/public/app/).
    // SaaS dev / everything else: root-relative base for the Vite dev server.
    base: isWordPress ? './' : (isSaaS && isBuild ? '/app/' : '/'),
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
      outDir: isSandbox ? 'dist/sandbox' : 'dist/saas',
      // Vendor code changes far less often than app code, so splitting it into
      // its own long-cached chunks (with React kept whole to preserve a single
      // React instance) trims the app bundle and improves repeat-load caching.
      // The consolidated `vendor` chunk is expected to be the largest; the limit
      // sits just above it so genuine growth still surfaces a warning.
      chunkSizeWarningLimit: 1100,
      rollupOptions: {
        input: {
          'index': path.resolve(__dirname, 'saas.html'),
        },
        output: {
          manualChunks(id) {
            if (!id.includes('node_modules')) {
              return undefined
            }
            // Keep the whole React runtime (incl. router + scheduler) together
            // so there is never more than one React instance across chunks.
            if (/[\\/]node_modules[\\/](react|react-dom|react-router|react-router-dom|scheduler)[\\/]/.test(id)) {
              return 'react-vendor'
            }
            // recharts + its d3 dependencies: large and used on a few screens.
            if (id.includes('recharts') || id.includes('/d3-') || id.includes('/d3/')) {
              return 'charts'
            }
            if (id.includes('@radix-ui')) {
              return 'radix'
            }
            // Leaf libraries that are self-contained and safe to isolate.
            if (id.includes('lucide-react')) {
              return 'icons'
            }
            if (id.includes('@uiw') || id.includes('codemirror')) {
              return 'editor'
            }
            if (id.includes('@dnd-kit')) {
              return 'dnd'
            }
            return 'vendor'
          },
        },
      },
    } : {
      outDir: 'dist/dev',
    },
  }
})
