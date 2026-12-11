const { defineCapacitorConfig } = require('@quasar/app-vite/capacitor')

module.exports = defineCapacitorConfig({
  appId: 'io.github.jvacode.assetflow',
  appName: 'AssetFlow',

  // The app is served from http://localhost inside the WebView, so the API (plain http on a
  // LAN / Tailscale address during development) is not blocked as mixed content.
  server: {
    androidScheme: 'http',
    cleartext: true,
  },

  plugins: {
    // Route fetch/XHR through the native HTTP stack: no CORS preflight, works with http:// APIs.
    CapacitorHttp: { enabled: true },
  },
})
