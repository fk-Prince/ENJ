// https://nuxt.com/docs/api/configuration/nuxt-config
import { colors } from './tailwind.theme'

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  modules: ['@nuxtjs/tailwindcss'],
  tailwindcss: {
    cssPath: '~/assets/css/main.css'
  },
  app: {
    head: {
      htmlAttrs: { lang: 'en' },
      meta: [{ name: 'theme-color', content: colors.secondary.DEFAULT }]
    }
  },
  nitro: {
    // The flags of all countries, like /flags/PH.svg. The path starts in the folder "server", also when there is none.
    publicAssets: [{ dir: '../node_modules/country-flag-icons/3x2', baseURL: '/flags', maxAge: 60 * 60 * 24 * 30 }]
  },
  // Filled in from .env, see .env.example. No address has a trailing slash.
  runtimeConfig: {
    // Another address of Laravel, only for the Nuxt server: NUXT_INTERNAL_API
    internalApi: '',
    public: {
      // Laravel URL. Set NUXT_PUBLIC_BACKEND_API in .env
      backendApi: '',
      // The student portal on its own domain, and the eLMS: NUXT_PUBLIC_PORTAL_URL and NUXT_PUBLIC_SITE_URL. Without the first there is one website.
      portalUrl: '',
      siteUrl: '',
      // Laravel for the portal, when that isn't on the portal's own domain: NUXT_PUBLIC_PORTAL_API
      portalApi: '',
      // Name of Laravel's CSRF cookie. Override with NUXT_PUBLIC_XSRF_COOKIE
      xsrfCookie: 'XSRF-TOKEN'
    }
  }
})
