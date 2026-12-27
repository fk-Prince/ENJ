<script setup lang="ts">
import logo from '~/assets/images/enj-logo.png';

const loginOpen = useLoginDialog();
const menuOpen = ref(false);
/** The portal has one short page, with its own Log in button. */
const { isPortal, linkTo } = useSite();

const links = [
  { label: 'Campus Helpdesk', href: '#helpdesk' },
  { label: 'FAQ', href: '#faq' },
];
</script>

<template>
  <header
    class="sticky top-0 z-40 -mb-header bg-white/90 shadow-[0_1px_6px_rgb(12_43_75/0.14)] backdrop-blur"
    @keydown.esc="menuOpen = false"
  >
    <div class="flex h-header items-center gap-2 px-4 sm:gap-4 sm:px-7">
      <a href="/" class="flex min-w-0 items-center gap-2 rounded-lg sm:gap-3">
        <img :src="logo" alt="" width="308" height="301" class="h-[3.25rem] w-auto shrink-0" />
        <span class="text-balance text-xs font-semibold leading-tight sm:text-base lg:text-xl xl:text-2xl">
          ENJ Universal Skills Development Institute
        </span>
      </a>

      <a v-if="isPortal" :href="linkTo('/')" class="ml-auto inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[0.9375rem] font-medium transition-colors hover:bg-secondary-100">eLMS</a>

      <nav v-if="!isPortal" aria-label="Main" class="ml-auto hidden items-center gap-2 md:flex">
        <a
          v-for="link in links"
          :key="link.href"
          :href="link.href"
          class="whitespace-nowrap rounded-full px-4 py-2.5 text-[0.9375rem] font-medium transition-colors hover:bg-secondary-100"
        >
          {{ link.label }}
        </a>
      </nav>

      <button v-if="!isPortal" type="button" class="pill-primary ml-auto shrink-0 whitespace-nowrap px-4 text-[0.9375rem] sm:px-7 md:ml-0" @click="loginOpen = true">
        Log in
      </button>

      <button
        v-if="!isPortal"
        type="button"
        class="-mr-2 grid size-11 shrink-0 place-items-center rounded-full hover:bg-secondary-100 md:hidden"
        :aria-expanded="menuOpen"
        aria-controls="mobile-menu"
        :aria-label="menuOpen ? 'Close menu' : 'Open menu'"
        @click="menuOpen = !menuOpen"
      >
        <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
          <path :d="menuOpen ? 'M6 6l12 12M18 6L6 18' : 'M4 7h16M4 12h16M4 17h16'" />
        </svg>
      </button>
    </div>

    <nav v-if="!isPortal" v-show="menuOpen" id="mobile-menu" aria-label="Mobile" class="border-t border-secondary-200 bg-white px-4 py-2 md:hidden">
      <a
        v-for="link in links"
        :key="link.href"
        :href="link.href"
        class="block rounded-lg px-3 py-3 font-medium hover:bg-secondary-50"
        @click="menuOpen = false"
      >
        {{ link.label }}
      </a>
    </nav>
  </header>
</template>
