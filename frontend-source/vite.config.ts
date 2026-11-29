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
 * enrollers are the rules that add people to programs, distributors and
 * groups when something happens to them. The server ships their routes in
 * Plus, Pro and on Siren Cloud only.
 *
 * conditionSets is the condition set screens, on Plus, Pro and Siren Cloud,
 * where the condition set module ships.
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
    enrollers: false,
    moveToCloud: false,
    conditionSets: false,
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
    enrollers: false,
    moveToCloud: false,
    conditionSets: false,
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
    enrollers: true,
    moveToCloud: false,
    conditionSets: true,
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
    enrollers: true,
    moveToCloud: false,
    conditionSets: true,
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
    enrollers: false,
    moveToCloud: true,
    conditionSets: false,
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
    enrollers: true,
    moveToCloud: false,
    conditionSets: true,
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

/** Lite's stand-ins for the enroller modules shared screens import, which every edition without enrollers uses. */
const enrollerStandIns: Record<string, string> = Object.fromEntries(
  Object.entries(litePaidSources.replaced).filter(([file]) => file.startsWith('src/service/screens/enrollers/'))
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
 * A replaced module is a paid store or enroller module that Lite screens do
 * call. It compiles to the inert file named for it instead, which holds,
 * loads and renders nothing.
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

/**
 * The React modules a WordPress build reads from WordPress's own scripts, the
 * browser global each one is, and every name the app or a dependency may
 * import from it.
 *
 * WordPress registers `react` and `react-dom` as default scripts from 6.4,
 * the plugin's minimum, and the plugin may not bundle its own copy (Detailed
 * Plugin Guidelines, 13). The names are React's public API as of 18.2.0,
 * which WordPress 6.4 and 6.5 ship (18.3 added only `act` and deprecation
 * warnings), plus the names React 19 adds, which read as undefined on 18
 * exactly as they did from the bundled copy. Left out on purpose: React's
 * internals, the test-only `act`, and the APIs React 19 removes
 * (`createFactory`, `findDOMNode`, `render`, `hydrate`,
 * `unmountComponentAtNode`, `unstable_renderSubtreeIntoContainer`).
 * Importing a name that is not listed fails the build, so none of those can
 * arrive unnoticed.
 */
const wordpressReactGlobals: Record<string, { global: string, names: string[] }> = {
  'react': {
    global: 'React',
    names: [
      'Children', 'Component', 'Fragment', 'Profiler', 'PureComponent', 'StrictMode', 'Suspense',
      'cloneElement', 'createContext', 'createElement', 'createRef', 'forwardRef', 'isValidElement',
      'lazy', 'memo', 'startTransition', 'useCallback', 'useContext', 'useDebugValue',
      'useDeferredValue', 'useEffect', 'useId', 'useImperativeHandle', 'useInsertionEffect',
      'useLayoutEffect', 'useMemo', 'useReducer', 'useRef', 'useState', 'useSyncExternalStore',
      'useTransition', 'version',
      // Added in React 19.
      'cache', 'use', 'useActionState', 'useOptimistic',
    ],
  },
  'react-dom': {
    global: 'ReactDOM',
    names: [
      'createPortal', 'flushSync', 'unstable_batchedUpdates', 'version',
      // Added in React 19.
      'preconnect', 'prefetchDNS', 'preinit', 'preinitModule', 'preload', 'preloadModule',
      'requestFormReset', 'useFormState', 'useFormStatus',
    ],
  },
  'react-dom/client': {
    global: 'ReactDOM',
    names: ['createRoot', 'hydrateRoot'],
  },
}

/**
 * The JSX runtime of the WordPress builds: our own small module, which makes
 * elements with WordPress's `React.createElement`, used on every WordPress
 * version (see the module for why). `react/jsx-dev-runtime` maps to it too,
 * so a build that calls `jsxDEV`, which no production build does, fails.
 */
const wordpressJsxRuntime = path.resolve(__dirname, 'src/platform/wordpress/jsx-runtime.ts')
const jsxRuntimeSources = ['react/jsx-runtime', 'react/jsx-dev-runtime']

/**
 * react-is for the WordPress builds, which knows the element symbols of
 * React 18 and 19, since WordPress may load either (see the module).
 */
const wordpressReactIs = path.resolve(__dirname, 'src/platform/wordpress/react-is.ts')

/**
 * Markers of an inlined React. The first three are Plugin Check's (React_Usage_Check
 * in Plugin Check 2.2.0): the pre-19 element symbol with the element
 * factory's `_owner` field, React's internals export, and react-dom's fiber
 * key. React 19 renamed its internals and its element symbol and dropped
 * `_owner` from production elements, so the last three find a React 19 copy:
 * the internals exports of react and react-dom, and the new element symbol
 * with an element object literal (`{ $$typeof, type, key, ... }`), which only
 * React's element factories write.
 */
const inlinedReactMarkers: Array<[string, (code: string) => boolean]> = [
  ['react or react/jsx-runtime', (code) => /(['"`])react\.element\1/.test(code) && /_owner\s*:/.test(code)],
  ['react', (code) => /__SECRET_INTERNALS_DO_NOT_USE_OR_YOU_WILL_BE_FIRED\s*[:=][^=]/.test(code)],
  ['react-dom', (code) => /__reactFiber\$|__reactInternalInstance\$/.test(code)],
  ['react 19 or react/jsx-runtime 19', (code) => /(['"`])react\.transitional\.element\1/.test(code) && /\$\$typeof\s*:[^,{}]+,\s*type\s*(?::[^,{}]+)?,\s*key\b/.test(code)],
  ['react 19', (code) => /__CLIENT_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE\s*[:=][^=]/.test(code)],
  ['react-dom 19', (code) => /__DOM_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE\s*[:=][^=]/.test(code)],
]

/**
 * The names React 19 removed. The mapping above leaves them out, so a named
 * import or a read through `import * as` fails the build on its own. A
 * default import or a CommonJS `require` gets the whole global instead, and
 * findRemovedReactReads() catches those.
 */
const react19RemovedNames: Record<string, string[]> = {
  'react': ['createFactory'],
  'react-dom': ['findDOMNode', 'hydrate', 'render', 'unmountComponentAtNode', 'unstable_renderSubtreeIntoContainer'],
}

type Node = { type: string, start?: number, [key: string]: unknown }

function walk(node: unknown, visit: (node: Node) => void): void {
  if (Array.isArray(node)) {
    node.forEach((child) => walk(child, visit))
  } else if (node && typeof node === 'object' && typeof (node as Node).type === 'string') {
    visit(node as Node)
    for (const [key, value] of Object.entries(node)) {
      if (key !== 'type' && value && typeof value === 'object') walk(value, visit)
    }
  }
}

/**
 * Finds reads of a name React 19 removed, such as `ReactDOM.render`, from a
 * binding that holds the whole `react` or `react-dom` module: a default or
 * namespace import, the variable CommonJS's `require` becomes, and plain
 * aliases of those. It works on the module's syntax tree, because names such
 * as `render` are too common to search for in the output.
 */
function findRemovedReactReads(ast: unknown): Array<{ module: string, name: string, start?: number }> {
  const moduleOf = (source: unknown) => {
    const name = String(source).replace(/^\0+/, '').replace(/^wordpress-react:/, '').replace(/\?.*$/, '')
    return react19RemovedNames[name] ? name : null
  }
  const bindings = new Map<string, string>()
  const namespaces = new Set<string>()
  walk(ast, (node) => {
    if (node.type !== 'ImportDeclaration') return
    const module = moduleOf((node.source as Node).value)
    if (!module) return
    for (const specifier of node.specifiers as Node[]) {
      const imported = (specifier.imported as Node | undefined)?.name
      const local = (specifier.local as Node).name as string
      if (specifier.type !== 'ImportSpecifier' || imported === 'default') bindings.set(local, module)
      if (specifier.type === 'ImportNamespaceSpecifier') namespaces.add(local)
    }
  })
  if (bindings.size === 0) return []

  // An expression that yields the module: a binding, `binding.default`, or a
  // call with a binding as an argument (interop helpers).
  const held = (node: Node | null | undefined): string | undefined => {
    if (!node) return undefined
    if (node.type === 'Identifier') return bindings.get(node.name as string)
    if (node.type === 'MemberExpression' && !node.computed && (node.property as Node).name === 'default') return held(node.object as Node)
    if (node.type === 'CallExpression') return (node.arguments as Node[]).map(held).find(Boolean)
    return undefined
  }
  for (let grew = true; grew;) {
    grew = false
    walk(ast, (node) => {
      const [target, value] = node.type === 'VariableDeclarator' ? [node.id as Node, node.init as Node]
        : node.type === 'AssignmentExpression' ? [node.left as Node, node.right as Node] : [null, null]
      const module = target?.type === 'Identifier' && !bindings.has(target.name as string) ? held(value) : undefined
      if (module) {
        bindings.set(target!.name as string, module)
        grew = true
      }
    })
  }

  const reads: Array<{ module: string, name: string, start?: number }> = []
  walk(ast, (node) => {
    // Rollup already rejects a missing name read straight off `import * as`.
    if (node.type !== 'MemberExpression' || namespaces.has((node.object as Node).name as string)) return
    const module = held(node.object as Node)
    const property = node.property as Node
    const name = node.computed ? (property.type === 'Literal' ? property.value : undefined) : property.name
    if (module && typeof name === 'string' && react19RemovedNames[module].includes(name)) {
      reads.push({ module, name, start: node.start })
    }
  })
  return reads
}

/**
 * Makes a WordPress build use the React that WordPress loads.
 *
 * The bundles are ES modules, so Rollup's `external` with `output.globals`
 * does not apply (it only rewrites IIFE and UMD output). Instead, `react`,
 * `react-dom` and `react-dom/client` resolve to small modules that re-export
 * the browser global, the JSX runtimes and `react-is` resolve to our own
 * modules, and PHP
 * lists WordPress's `react` and `react-dom` scripts as dependencies of every
 * Siren script, so the globals exist before any Siren module runs. The
 * default export is the global itself, which is what CommonJS dependencies
 * get from `require('react')`.
 *
 * The build fails when code imports a name that is not mapped, when code
 * reads a name React 19 removed through the whole module, when React's own
 * source enters the module graph, or when an emitted file carries the
 * markers of an inlined React. It prints the names the build
 * actually used.
 */
export function wordpressReact(): Plugin {
  const prefix = '\0wordpress-react:'

  return {
    name: 'siren-wordpress-react',
    enforce: 'pre',
    resolveId(source) {
      if (jsxRuntimeSources.includes(source)) return wordpressJsxRuntime
      if (source === 'react-is') return wordpressReactIs
      return wordpressReactGlobals[source] ? prefix + source : null
    },
    load(id) {
      if (!id.startsWith(prefix)) return null

      const { global, names } = wordpressReactGlobals[id.slice(prefix.length)]

      // One pure read per name, so the bundle keeps only the names in use
      // and the build can list them.
      return [
        `const m = window.${global}`,
        'const read = (name) => m[name]',
        'export default m',
        ...names.map((name) => `export const ${name} = /* @__PURE__ */ read(${JSON.stringify(name)})`),
      ].join('\n')
    },
    moduleParsed(info) {
      if (info.id.startsWith(prefix) || !info.code || !info.ast) return
      const removed = Object.values(react19RemovedNames).flat()
      if (!removed.some((name) => info.code!.includes(name))) return
      for (const read of findRemovedReactReads(info.ast)) {
        this.error({
          message: `${path.relative(__dirname, info.id)} reads ${wordpressReactGlobals[read.module].global}.${read.name}, which React 19 removed. WordPress may load React 19, where this breaks.`,
          id: info.id,
          pos: read.start,
        })
      }
    },
    onLog(_level, log) {
      // Rollup fails a missing named import by itself, and only warns about a
      // missing member read through `import * as`. Both fail here.
      const exporter = `${log.exporter ?? ''}${log.message}`
      if (log.code === 'MISSING_EXPORT' && (exporter.includes(prefix) || exporter.includes('jsx-runtime.ts'))) {
        this.error(log)
      }
    },
    generateBundle(_options, bundle) {
      const bundled = [...this.getModuleIds()].filter((id) => /[\\/]node_modules[\\/](react|react-dom|scheduler)[\\/]/.test(id))
      if (bundled.length > 0) {
        this.error(`React's own source entered a WordPress build: ${bundled.join(', ')}`)
      }

      const used: Record<string, Set<string>> = {}
      for (const file of Object.values(bundle)) {
        if (file.type !== 'chunk') continue

        for (const [label, matches] of inlinedReactMarkers) {
          if (matches(file.code)) {
            this.error(`${file.fileName} carries an inlined copy of ${label}.`)
          }
        }

        for (const [id, module] of Object.entries(file.modules)) {
          if (!id.startsWith(prefix) && id !== wordpressJsxRuntime) continue
          const source = id === wordpressJsxRuntime ? 'react/jsx-runtime' : id.slice(prefix.length)
          used[source] ??= new Set()
          module.renderedExports.forEach((name) => used[source].add(name))
        }
      }

      for (const [source, names] of Object.entries(used)) {
        const target = wordpressReactGlobals[source] ? `window.${wordpressReactGlobals[source].global}` : 'src/platform/wordpress/jsx-runtime.ts'
        console.info(`[siren-wordpress-react] ${source} -> ${target}: ${[...names].sort().join(', ')}`)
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

  if (features.conditionSets) {
    wordpressEntries['condition-sets'] = path.resolve(__dirname, 'src/platform/wordpress/entries/condition-sets.tsx')
  }

  if (features.collaboratorGroups) {
    wordpressEntries['collaborator-groups'] = path.resolve(__dirname, 'src/platform/wordpress/entries/collaborator-groups.tsx')
  }

  // The Enrollers page, which only the Plus and Pro editions' servers register.
  if (features.enrollers) {
    wordpressEntries['enrollers'] = path.resolve(__dirname, 'src/platform/wordpress/entries/enrollers.tsx')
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
  if (isWordPress) {
    plugins.unshift(wordpressReact())
  }
  if (mode === 'wordpress-lite') {
    plugins.unshift(unshippedModules(litePaidSources.stubbed, litePaidSources.replaced))
  } else if (isWordPress && !features.enrollers) {
    // Essentials and the connector have no enrollers either. The enroller
    // pieces their shared screens import compile to Lite's stand-ins, so the
    // bundle carries no enroller route, client or word.
    plugins.unshift(unshippedModules([], enrollerStandIns))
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
