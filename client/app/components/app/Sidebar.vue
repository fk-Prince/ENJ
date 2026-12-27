<script setup lang="ts">
import logo from '~/assets/images/enj-logo.png';

defineEmits<{ navigate: [] }>();

const user = useUser();
const nav = computed(() => navFor(user.value?.role));
</script>

<template>
  <div class="relative isolate h-full overflow-hidden bg-secondary-800 text-white">
    <!-- The seal again, faint and cut off by the corner. Outside the part below, so it never makes the menu scroll. -->
    <img :src="logo" alt="" width="308" height="301" class="pointer-events-none absolute -bottom-12 -left-24 -z-10 h-72 w-auto max-w-none opacity-[0.09] [@media(max-height:820px)]:hidden" />
    <!-- Only scrolls when the screen is too low for the whole menu. -->
    <div class="flex h-full flex-col overflow-y-auto px-3 pb-5 pt-6 [@media(max-height:760px)]:pb-3 [@media(max-height:760px)]:pt-4 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
      <NuxtLink :to="user?.role === 'super_admin' ? '/admin' : '/home'" class="mx-auto shrink-0 rounded-full" aria-label="ENJ first page" @click="$emit('navigate')">
        <img :src="logo" alt="" width="308" height="301" class="h-28 w-auto [@media(max-height:760px)]:h-20" />
      </NuxtLink>
      <nav aria-label="Main" class="mt-8 flex [@media(max-height:760px)]:mt-4 flex-1 flex-col gap-0.5">
        <AppSidebarLink v-for="item in nav" :key="item.to" :item="item" @navigate="$emit('navigate')" />
        <AppSidebarLink v-if="user?.role !== 'super_admin'" :item="appHelp" class="mt-auto" @navigate="$emit('navigate')" />
      </nav>
    </div>
  </div>
</template>
