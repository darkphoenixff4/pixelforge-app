import inertia from '@inertiajs/vite';
import {wayfinder} from '@laravel/vite-plugin-wayfinder';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import {bunny} from 'laravel-vite-plugin/fonts';
import {defineConfig, lazyPlugins} from 'vite-plus';
import browserslist from 'browserslist';
import {browserslistToTargets} from 'lightningcss';
import components from "unplugin-vue-components/vite";
import autoImport from "unplugin-auto-import/vite";
import iconsResolver from "unplugin-icons/resolver";
import icons from "unplugin-icons/vite";
import { ElementPlusResolver as elementPlusResolver } from "unplugin-vue-components/resolvers";
import { exec } from "node:child_process";
import { promisify } from "node:util";
import type { Plugin } from "vite";

const execAsync = promisify(exec);

function enumsToTypescript(): Plugin {
    const generate = () => execAsync("php artisan enum:to-typescript");

    return {
        name: "enums-to-typescript",
        enforce: "pre",
        async buildStart() {
            try {
                await generate();
            } catch (error) {
                this.error(`Error generating Typescript enums: ${error}`);
            }
        },
        async handleHotUpdate({ file, server }) {
            if (!/\/app\/Enums\/.*\.php$/.test(file.replaceAll("\\", "/"))) {
                return;
            }

            try {
                await generate();
                server.config.logger.info("Typescript enums regenerated");
            } catch (error) {
                server.config.logger.error(`Error generating Typescript enums: ${error}`);
            }
        }
    }
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        autoImport({
            resolvers: [elementPlusResolver({ importStyle: false })],
        }),
        components({
            dirs: ["resources/js/components"],
            dts: true,
            directoryAsNamespace: true,
            globalNamespaces: ["global"],
            resolvers: [
                iconsResolver({
                    alias: {
                        fas: "fa6-solid",
                        far: "fa6-regular",
                        fab: "fa6-brands",
                    },
                }),
                elementPlusResolver({ importStyle: false }),
            ],
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
        enumsToTypescript(),
        icons({
            compiler: "vue3",
            autoInstall: true,
            iconCustomizer(collection, icon, props) {
                const name = `${collection}:${icon}`;
                if (name === "fa6-solid:cart-shopping") {
                    props.width = "26.25px";
                    props.height = "26.25px";
                }
            },
        }),
    ]),
    css: {
        transformer: 'lightningcss',
        lightningcss: {
            targets: browserslistToTargets(browserslist('>= 0.25%'))
        }
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
    },
    build: {
        cssMinify: 'lightningcss'
    }
});
