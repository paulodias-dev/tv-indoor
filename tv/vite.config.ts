import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// O alvo legado definitivo depende da matriz de aparelhos da ME-04/06.
export default defineConfig({
  plugins: [react()],
  server: { port: 5174, strictPort: true },
});
