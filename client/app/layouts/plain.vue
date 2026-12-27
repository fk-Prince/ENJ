<script setup lang="ts">
/** Only links and the page. For whom: hasPlainUi(). */
const theme = useAppTheme();
const route = useRoute();
const user = useUser();
const { logOut, error } = useLogOut();

const isAdminArea = computed(() => /^\/admin(\/|$)/.test(route.path));
const links = computed(() => (isAdminArea.value ? [{ to: '/home', label: 'Home' }, ...adminNavFor(user.value?.role)] : navFor(user.value?.role)));

useHead({ htmlAttrs: { 'data-theme': theme } });
</script>

<template>
  <div class="min-h-svh bg-app-bg px-4 text-app-ink sm:px-7">
    <a href="#main" class="pill-primary fixed left-4 top-3 z-50 -translate-y-20 focus:translate-y-0">Skip to content</a>
    <header class="flex flex-wrap items-center justify-between gap-x-8 border-b border-app-line py-2">
      <nav :aria-label="isAdminArea ? 'Admin' : 'Main'">
        <ul class="flex flex-wrap gap-x-6">
          <li v-for="link in links" :key="link.to">
            <NuxtLink :to="link.to" class="flex min-h-11 items-center underline-offset-8 hover:underline aria-[current=page]:font-semibold aria-[current=page]:underline">{{ link.label }}</NuxtLink>
          </li>
        </ul>
      </nav>
      <div class="flex flex-wrap items-center gap-x-6">
        <NuxtLink :to="userPath(user?.uuid)" class="flex min-h-11 items-center underline-offset-8 hover:underline">{{ user?.name }}</NuxtLink>
        <button type="button" class="min-h-11 underline-offset-8 hover:underline" @click="logOut">Log out</button>
      </div>
      <p v-if="error" role="alert" class="w-full py-2 text-sm text-app-danger">{{ error }}</p>
    </header>
    <main id="main" class="pb-14 pt-6">
      <slot />
    </main>
  </div>
</template>
