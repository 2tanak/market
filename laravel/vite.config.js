import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import path from 'path';

export default defineConfig(({ mode }) => {
	const env = loadEnv(mode, process.cwd(), '');
	return {
		define: {
			'import.meta.env.VITE_URL': JSON.stringify(env.URL),
			'import.meta.env.VITE_PORT': JSON.stringify(env.PORT || '3000'),
		},
		server: {
        host: '0.0.0.0',
        port: 5173,
        strictPort: true, 
        cors: {
            origin: `http://${env.URL}`,
            credentials: true,
        },
        hmr: {
           host: env.URL,
		   
        },
    },
	 plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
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
        tailwindcss(),
    ],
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
 }
	
});	



