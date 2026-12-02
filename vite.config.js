import { defineConfig, minifySync } from 'vite'
import laravel from 'laravel-vite-plugin'
import { readFileSync, writeFileSync, mkdirSync, readdirSync, unlinkSync } from 'node:fs'
import { resolve } from 'node:path'
import { createHash } from 'node:crypto'
import { gzipSync } from 'node:zlib'

const ingameScripts = [
    'resources/js/ingame/init-globals.js',
    'resources/js/ingame/jquery-1.12.4.min.js',
    'resources/js/ingame/vendor/jquery-ui-1.12.1.js',
    'resources/js/ingame/vendor/anythingslider-1.9.7.js',
    'resources/js/ingame/core/00-modern-polyfills.js',
    'resources/js/ingame/core/01-vendor-plugins.js',
    'resources/js/ingame/core/02-core-ui-bbcode.js',
    'resources/js/ingame/core/03-combat-timers-cache.js',
    'resources/js/ingame/core/04-galaxy-messages-events.js',
    'resources/js/ingame/core/05-techtree-trader.js',
    'resources/js/ingame/core/06-alliance-expeditions.js',
    'resources/js/ingame/core/07-fleet-dispatcher.js',
    'resources/js/ingame/core/08-lifeforms-missiles-sortable.js',
    'resources/js/ingame/messages-pagination.js',
    'resources/js/ingame/chat.js',
    'resources/js/ingame/responsive.js',
]

const techtreeScripts = [
    'resources/js/ingame/jquery.js',
]

const realtimeScripts = [
    'node_modules/pusher-js/dist/web/pusher.min.js',
    'node_modules/laravel-echo/dist/echo.iife.js',
    'resources/js/ingame/echo.js',
]

const outgameScripts = [
    'resources/js/outgame/6b1759b4d8ae0aeb3b4f566299ad46.js',
    'resources/js/outgame/22838c9f0f7e8e3535367164b832ce.js',
    'resources/js/outgame/22ef0d59ed3309209b51ac1d7d8674.js',
    'resources/js/outgame/f02d853270851b55790fb41a4113e9.js',
    'resources/js/outgame/799ec2f0eba935380926ea7756db23.js',
    'resources/js/outgame/d0437255213d95b42db39070285d8c.js',
    'resources/js/outgame/0b5c68ed173515e7cb0965c287aa0c.js',
    'resources/js/outgame/4c590fd581de4bc24b47347d879e94.js',
    'resources/js/outgame/6871e1cb7f618a30edcba23801e23c.js',
    'resources/js/outgame/0136dd84cb21c44f18865ec6f6b10a.js',
    'resources/js/outgame/60cd95d4ce5cb91a86861f433773d1.js',
    'resources/js/outgame/b55eb79922e157d28e811c7452ab10.js',
]

/**
 * Concatenates legacy (non-ESM) JS files and integrates them with the Vite manifest.
 *
 * These scripts use jQuery globals and cannot be loaded as ES modules, so they are
 * concatenated as plain text rather than bundled by Rollup.
 *
 * - Dev mode:  a middleware serves the concatenated content at the source path so
 *              @vite() resolves correctly against the dev server.
 * - Build mode: files are written to the output dir and entries are injected into
 *               manifest.json so @vite() resolves correctly from the manifest.
 */
function concatLegacyBundles(bundles, outDir = 'public/build') {
    let command

    return {
        name: 'concat-legacy-bundles',

        configResolved(config) {
            command = config.command
        },

        configureServer(server) {
            for (const { src, files } of bundles) {
                server.middlewares.use((req, res, next) => {
                    if ((req.url ?? '').split('?')[0] === `/${src}`) {
                        const content = files
                            .map(f => readFileSync(resolve(f), 'utf-8'))
                            .join(';\n')
                        res.setHeader('Content-Type', 'application/javascript')
                        res.end(content)
                    } else {
                        next()
                    }
                })
            }
        },

        closeBundle: {
            order: 'post',
            handler() {
                if (command !== 'build') return

                const manifestPath = resolve(outDir, 'manifest.json')
                let manifest = {}
                try {
                    manifest = JSON.parse(readFileSync(manifestPath, 'utf-8'))
                } catch {
                    // manifest may not exist on first run
                }

                const assetsDir = resolve(outDir, 'assets')
                mkdirSync(assetsDir, { recursive: true })

                const activeCssFiles = new Set(
                    Object.values(manifest)
                        .map(entry => entry?.file)
                        .filter(file => typeof file === 'string' && file.startsWith('assets/') && file.endsWith('.css'))
                        .map(file => file.slice('assets/'.length))
                )

                for (const file of readdirSync(assetsDir)) {
                    if (
                        file.endsWith('.js')
                        || file.endsWith('.js.gz')
                        || file.endsWith('.css.gz')
                        || (file.endsWith('.css') && !activeCssFiles.has(file))
                    ) {
                        unlinkSync(resolve(assetsDir, file))
                    }
                }

                for (const { src, files, name } of bundles) {
                    const raw = files
                        .map(f => readFileSync(resolve(f), 'utf-8'))
                        .join(';\n')

                    const minified = minifySync(`${name}.js`, raw, {
                        compress: { toplevel: false },
                        mangle: { toplevel: false },
                    })

                    if (minified.errors.length > 0) {
                        throw new Error(`JS minification failed for ${name}.js: ${minified.errors.map(e => e.message).join(', ')}`)
                    }

                    const content = minified.code

                    const hash = createHash('sha256')
                        .update(content)
                        .digest('hex')
                        .slice(0, 8)

                    const fileName = `assets/${name}-${hash}.js`
                    writeFileSync(resolve(outDir, fileName), content)
                    manifest[src] = { file: fileName, src, isEntry: true }
                }

                writeFileSync(manifestPath, JSON.stringify(manifest, null, 2))

                for (const file of readdirSync(assetsDir)) {
                    if (file.endsWith('.js') || file.endsWith('.css')) {
                        const filePath = resolve(assetsDir, file)
                        writeFileSync(`${filePath}.gz`, gzipSync(readFileSync(filePath), { level: 9 }))
                    }
                }
            },
        },
    }
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/ingame.css',
                'resources/css/outgame.css',
            ],
            refresh: [
                'resources/js/**',
                'resources/views/**',
            ],
        }),
        concatLegacyBundles([
            { src: 'resources/js/ingame.js', files: ingameScripts, name: 'ingame' },
            { src: 'resources/js/outgame.js', files: outgameScripts, name: 'outgame' },
            { src: 'resources/js/techtree.js', files: techtreeScripts, name: 'techtree' },
            { src: 'resources/js/realtime.js', files: realtimeScripts, name: 'realtime' },
        ]),
    ],
})
