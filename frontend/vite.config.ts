/// <reference types="vitest/config" />
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import babel from '@rolldown/plugin-babel';
import { themeScript } from 'core-react/theme';
import path from 'node:path';
import { defineConfig, type Plugin } from 'vite';

/**
 * Script anti-flash du kit core-react, placé en tête de <head> : il pose data-theme (clair / sombre) sur <html>
 * avant le premier affichage, d'après le choix enregistré ou le réglage de l'appareil. Contenu constant du kit,
 * repris tel quel à chaque build pour rester aligné sur le store de thème.
 */
const themeInitScript = (): Plugin => ({
  name: 'data-school:theme-init-script',
  transformIndexHtml: () => [{ tag: 'script', children: themeScript, injectTo: 'head-prepend' }],
});

// LMS Digital School (port 5198, aligné sur CORS_ALLOW_ORIGIN et FRONTEND_URL de api/.env.local)
export default defineConfig({
  devtools: {
    apply: 'serve',
  },
  plugins: [themeInitScript(), react(), babel({ presets: [reactCompilerPreset()] })],
  resolve: {
    alias: {
      '@': path.resolve(import.meta.dirname, './src'),
    },
    dedupe: ['react', 'react-dom', 'styled-components', 'core-react', 'core-ts'],
  },
  server: { port: 5198, strictPort: true },
  preview: { port: 5198, strictPort: true },
  test: {
    environment: 'node',
    globals: true,
  },
});
