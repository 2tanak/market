import { defineConfig } from 'vitest/config';
import { loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';
import path from 'path';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const appHost = env.URL;

    return {
        plugins: [vue()],
        define: {
            'import.meta.env.VITE_URL': JSON.stringify(appHost),
            'import.meta.env.VITE_PORT': JSON.stringify(env.PORT || '3000'),
        },
        resolve: {
            alias: {
                vue: 'vue/dist/vue.esm-bundler.js',
                '@base_resources': path.resolve(__dirname, 'resources/js'),
                '@socket': path.resolve(__dirname, 'resources/js/socket'),
                '@base': path.resolve(__dirname, 'resources/js/socket'),
                '@modules': path.resolve(__dirname, 'Modules'),
                '@chat': path.resolve(__dirname, 'Modules/Chat/resources/assets/js'),
            },
        },
        test: {
            environment: 'happy-dom',
            environmentOptions: {
                happyDom: {
                    url: `http://${appHost}/`,
                },
            },
            include: ['Modules/**/tests/**/*.spec.js', 'tests/**/*.spec.js'],
            testTimeout: 15000,
        },
    };
});
