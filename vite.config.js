import { env } from 'node:process';
import { URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

const origin = new URL(env.CINE_VITE_ORIGIN ?? 'http://127.0.0.1:5173');
const appOrigin = new URL(env.APP_URL ?? 'http://127.0.0.1:8090').origin;

export default defineConfig({
    cacheDir: env.CINE_VITE_CACHE,
    server: {
        origin: origin.origin,
        cors: { origin: appOrigin },
        hmr: { host: origin.hostname, clientPort: Number(origin.port) },
    },
    plugins: [laravel({
        input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/player.js'],
        assets: 'resources/images/cinne-icon.svg',
        refresh: true,
    })],
});
