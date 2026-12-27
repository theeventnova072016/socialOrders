import { defineConfig } from 'vite';

export default defineConfig({
    base: './',
    server: {
        port: 5173,
        strictPort: true,
        proxy: {
            '/api': {
                target: process.env.SOCIALORDER_BACKEND_URL || 'http://127.0.0.1:8000',
                changeOrigin: true,
            },
        },
    },
    build: {
        outDir: '../public/portal',
        emptyOutDir: true,
    },
});
