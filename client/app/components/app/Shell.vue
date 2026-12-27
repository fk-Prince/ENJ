<script setup lang="ts">
/** Sidebar, top bar and page. The same for the eLMS and the admin area. */
defineProps<{ admin?: boolean }>();
const theme = useAppTheme();
const drawer = ref<HTMLDialogElement>();

useHead({ htmlAttrs: { 'data-theme': theme } });
</script>

<template>
  <div class="min-h-svh bg-app-bg text-app-ink lg:pl-sidebar">
    <a href="#main" class="pill-primary fixed left-4 top-3 z-50 -translate-y-20 focus:translate-y-0">Skip to content</a>

    <aside class="fixed inset-y-0 left-0 hidden w-sidebar lg:block">
      <AppSidebar :admin="admin" />
    </aside>

    <dialog ref="drawer" aria-label="Menu" class="app-drawer m-0 h-dvh max-h-none w-64 max-w-[80vw] bg-transparent p-0" @click.self="drawer?.close()">
      <AppSidebar :admin="admin" @navigate="drawer?.close()" />
      <button type="button" aria-label="Close menu" class="absolute right-2 top-2 grid size-11 place-items-center rounded-full text-white hover:bg-white/10" @click="drawer?.close()">
        <AppIcon name="close" />
      </button>
    </dialog>

    <AppTopBar :admin="admin" @open-menu="drawer?.showModal()" />
    <main id="main" class="px-4 pb-14 pt-2 sm:px-7">
      <slot />
    </main>
  </div>
</template>

<style scoped>
.app-drawer::backdrop {
  background-color: theme('colors.secondary.900 / 60%');
}

.app-drawer[open] {
  --from: -100%;
  animation: drawer 220ms theme('transitionTimingFunction.out-expo');
}

@keyframes drawer {
  from {
    opacity: 0.4;
    transform: translateX(var(--from));
  }
}

@media (prefers-reduced-motion: reduce) {
  .app-drawer[open] {
    --from: 0;
  }
}
</style>
