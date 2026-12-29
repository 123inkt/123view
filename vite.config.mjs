import Symfony from '@symfony/reprise/vite';
import {defineConfig} from 'vite';

export default defineConfig(({mode}) => ({
    plugins: [
        {
            // Vite strips the final suffix from dotted entry names when naming CSS.
            // Keep the theme keys distinct in Reprise's manifest.
            name: 'theme-css-names',
            generateBundle(_, bundle) {
                for (const chunk of Object.values(bundle)) {
                    if (chunk.type !== 'chunk' || !chunk.isEntry || !chunk.name.startsWith('app.')) {
                        continue;
                    }
                    for (const file of chunk.viteMetadata.importedCss) {
                        bundle[file].names = [`${chunk.name}.css`];
                    }
                }
            },
        },
        Symfony({
            stimulus: {
                controllersJson: 'assets/controllers.json',
                controllersDir: 'assets/ts/controllers',
            },
        }),
    ],
    input: {
        app: './assets/app.ts',
        'app.dark': './assets/app.dark.ts',
        'app.light': './assets/app.light.ts',
        'bs.theme': './assets/bootstrap-theme.ts',
    },
    build: {
        sourcemap: mode === 'development',
        minify: mode !== 'development',
    },
}));
