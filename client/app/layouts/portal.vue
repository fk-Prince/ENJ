<script setup lang="ts">
import logo from '~/assets/images/enj-logo.png';

/** The student portal: a bar over the whole width, with the menu below it on the left. */
const theme = useAppTheme(true);
const { linkTo } = useSite();
useHead({ htmlAttrs: { 'data-theme': theme } });

/** On a computer the menu stays open until someone closes it. On a phone it slides over the page. */
const isOpen = useCookie<boolean>('enj-portal-menu', { default: () => true, maxAge: 60 * 60 * 24 * 365, sameSite: 'lax' });
const drawer = ref<HTMLDialogElement>();
const year = computed(() => useToday().value.slice(0, 4));
</script>

<template>
  <div class="flex min-h-svh flex-col bg-app-bg text-app-ink">
    <a href="#main" class="pill-primary fixed left-4 top-3 z-50 -translate-y-20 focus:translate-y-0">Skip to content</a>
    <header class="sticky top-0 z-30 flex h-16 items-center gap-2 bg-secondary-800 px-3 text-white sm:px-5">
      <button type="button" class="grid size-11 place-items-center rounded-full transition-colors hover:bg-white/10 lg:hidden" aria-label="Open menu" @click="drawer?.showModal()"><AppIcon name="menu" class="!size-6" /></button>
      <button type="button" class="hidden size-11 place-items-center rounded-full transition-colors hover:bg-white/10 lg:grid" :aria-label="isOpen ? 'Close menu' : 'Open menu'" :aria-expanded="isOpen" aria-controls="portal-menu" @click="isOpen = !isOpen"><AppIcon name="menu" class="!size-6" /></button>
      <NuxtLink :to="linkTo('/portal/home')" class="flex min-w-0 items-center gap-3 rounded-lg px-1.5">
        <img :src="logo" alt="" width="308" height="301" class="h-11 w-auto" />
        <span class="truncate text-lg font-semibold max-sm:sr-only">Student portal</span>
      </NuxtLink>
      <span class="flex-1" />
      <NuxtLink :to="linkTo('/home')" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-white/25 px-4 text-sm font-medium transition-colors hover:bg-white/10" aria-label="Back to the eLMS"><AppIcon name="left" class="!size-3.5" />eLMS</NuxtLink>
      <AppAccountMenu area="portal" />
    </header>

    <aside v-show="isOpen" id="portal-menu" class="fixed bottom-0 left-0 top-16 z-20 w-64 bg-app-card max-lg:!hidden"><PortalMenu /></aside>
    <dialog ref="drawer" aria-label="Menu" class="portal-drawer m-0 h-dvh max-h-none w-72 max-w-[85vw] bg-app-card p-0 text-app-ink" @click.self="drawer?.close()">
      <div class="flex h-16 items-center justify-between bg-secondary-800 pl-5 pr-3 text-white">
        <span class="font-semibold">Student portal</span>
        <button type="button" class="grid size-11 place-items-center rounded-full hover:bg-white/10" aria-label="Close menu" @click="drawer?.close()"><AppIcon name="close" /></button>
      </div>
      <PortalMenu @navigate="drawer?.close()" />
    </dialog>

    <div class="flex flex-1 flex-col" :class="isOpen ? 'lg:pl-64' : ''">
      <main id="main" class="w-full flex-1 px-4 py-5 sm:px-6"><slot /></main>
      <footer class="px-6 py-8 text-center text-sm text-app-muted">© {{ year }} ENJ Universal Skills Development Institute, Inc. All rights reserved.</footer>
    </div>
  </div>
</template>

<style scoped>
.portal-drawer::backdrop {
  background-color: theme('colors.secondary.900 / 60%');
}

.portal-drawer[open] {
  animation: drawer 220ms theme('transitionTimingFunction.out-expo');
}

@keyframes drawer {
  from {
    opacity: 0.4;
    transform: translateX(-100%);
  }
}

@media (prefers-reduced-motion: reduce) {
  .portal-drawer[open] {
    animation: none;
  }
}
</style>
