import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  // une seule origine pour le navigateur : pas de CORS, cookie JWT SameSite=Strict
  // cors: false : sinon Vite renvoie Access-Control-Allow-Origin à toute origine localhost
  server: { cors: false, proxy: { '/api': 'http://backend:8000' } },
})
