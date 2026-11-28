import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';
import path from 'path';

export default defineConfig({
    plugins: [vue()],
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
                url: 'http://127.0.0.1/',
            },
        },
        include: ['Modules/**/tests/**/*.spec.js', 'tests/**/*.spec.js'],
        testTimeout: 15000,
    },
});
