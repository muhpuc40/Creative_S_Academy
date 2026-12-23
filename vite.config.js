import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { networkInterfaces } from 'node:os';

/** This PC's address on the local network (e.g. 192.168.0.105), for `composer dev:lan`. */
function lanAddress() {
    for (const list of Object.values(networkInterfaces())) {
        for (const net of list ?? []) {
            if (net.family === 'IPv4' && ! net.internal && /^(10\.|172\.(1[6-9]|2\d|3[01])\.|192\.168\.)/.test(net.address)) {
                return net.address;
            }
        }
    }
    return 'localhost';
}

export default defineConfig(({ mode }) => {
    // `vite --mode lan` (composer dev:lan): reachable from phones / other PCs on the same Wi-Fi.
    // The page then loads CSS/JS from this PC's network address; set VITE_DEV_HOST in .env to pick one yourself.
    const lan = mode === 'lan';
    const host = loadEnv(mode, process.cwd(), '').VITE_DEV_HOST || lanAddress();

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js'],
                refresh: true,
            }),
            tailwindcss(),
        ],
        server: {
            ...(lan ? { host: '0.0.0.0', origin: `http://${host}:5173`, hmr: { host }, cors: true } : {}),
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});
