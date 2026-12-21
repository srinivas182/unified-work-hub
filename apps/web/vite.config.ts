/// <reference types="vitest/config" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// https://vite.dev/config/
export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    port: 5173,
    // Local workspaces: http://app.uwh.localhost:5173 (sign-up) and
    // http://<slug>.uwh.localhost:5173. *.localhost always resolves to this machine.
    allowedHosts: ['.uwh.localhost'],
    // The Laravel API runs on :8000. The Host header is kept, so the API sees
    // the workspace address and cookies stay first-party (ADR-0014).
    proxy: {
      '/api': { target: 'http://localhost:8000', changeOrigin: false },
      '/sanctum': { target: 'http://localhost:8000', changeOrigin: false },
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
    css: false,
  },
});
