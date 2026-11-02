// Bundles the block editor script and the front-end script into build/, readable and unminified (the plugin
// directory asks for human-readable code; the sources ship beside them). React's JSX runtime comes from WordPress
// (the react-jsx-runtime script, window.ReactJSXRuntime), so nothing of React is bundled.
import { build } from 'esbuild'

const wordpressGlobals = {
  name: 'wordpress-globals',
  setup(b) {
    b.onResolve({ filter: /^react\/jsx-runtime$/ }, (args) => ({ path: args.path, namespace: 'wordpress-global' }))
    b.onLoad({ filter: /.*/, namespace: 'wordpress-global' }, () => ({ contents: 'module.exports = window.ReactJSXRuntime', loader: 'js' }))
  },
}

await build({
  entryPoints: { editor: 'src/editor.tsx', view: 'src/view.ts', admin: 'src/admin.ts' },
  outdir: 'build',
  bundle: true,
  format: 'iife',
  target: 'es2019',
  jsx: 'automatic',
  minify: false,
  legalComments: 'inline',
  plugins: [wordpressGlobals],
  logLevel: 'info',
})
