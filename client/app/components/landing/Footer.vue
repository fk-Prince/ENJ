<script setup lang="ts">
import logo from '~/assets/images/enj-logo.png';

const year = new Date().getFullYear();
const { isPortal } = useSite();
</script>

<template>
  <footer class="border-t border-secondary-200 px-6 py-8">
    <div class="mx-auto flex max-w-[80rem] flex-col gap-6 md:flex-row md:items-center md:justify-between">
      <div class="flex items-center gap-4">
        <img :src="logo" alt="ENJ seal" width="308" height="301" loading="lazy" class="h-16 w-auto" />
        <p class="text-sm leading-relaxed text-secondary-700">
          © {{ year }} ENJ Universal Skills Development Institute, Inc.
        </p>
      </div>
      <nav v-if="!isPortal" aria-label="Footer" class="-mx-3 flex flex-wrap text-sm font-medium">
        <a href="#helpdesk" class="px-3 py-3 underline-offset-4 hover:underline">Campus Helpdesk</a>
        <a href="#faq" class="px-3 py-3 underline-offset-4 hover:underline">FAQ</a>
        <a href="#main" class="px-3 py-3 underline-offset-4 hover:underline">Back to top</a>
      </nav>
    </div>
  </footer>
</template>
