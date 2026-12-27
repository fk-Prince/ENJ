<script setup lang="ts">
import type { NavItem } from '~/utils/appNav';

/** A part of the website next to the eLMS: its pages are tabs below the top bar, so they get the whole width. */
const props = defineProps<{ area: 'admin'; label: string; nav: Pick<NavItem, 'to' | 'label'>[] }>();
const theme = useAppTheme();
const route = useRoute();

useHead({ htmlAttrs: { 'data-theme': theme } });

// On a phone the open page could be off the screen.
const tabs = ref<HTMLElement>();
const showCurrent = () => {
  const link = tabs.value?.querySelector<HTMLElement>('[aria-current]');
  if (tabs.value && link) tabs.value.scrollLeft = link.offsetLeft - (tabs.value.clientWidth - link.offsetWidth) / 2;
};
onMounted(showCurrent);
watch(() => route.path, showCurrent, { flush: 'post' });
/** A page below the one in the menu, like one employee. */
const isBelow = (to: string) => to !== `/${props.area}` && route.path.startsWith(`${to}/`);
</script>

<template>
  <div class="min-h-svh bg-app-bg text-app-ink">
    <a href="#main" class="pill-primary fixed left-4 top-3 z-50 -translate-y-20 focus:translate-y-0">Skip to content</a>
    <div class="bg-app-card">
      <div class="mx-auto max-w-[96rem]">
        <AppTopBar :area="area" />
        <nav ref="tabs" :aria-label="label" class="relative overflow-x-auto px-4 [scrollbar-width:none] sm:px-7 [&::-webkit-scrollbar]:hidden">
          <ul class="flex min-w-max gap-7">
            <li v-for="item in nav" :key="item.to">
              <NuxtLink :to="item.to" class="flex min-h-12 items-center border-b-[3px] border-transparent font-medium text-app-muted transition-colors hover:text-app-ink focus-visible:-outline-offset-4 aria-[current=page]:border-primary-500 aria-[current=page]:text-app-ink" :class="isBelow(item.to) ? '!border-primary-500 !text-app-ink' : ''" v-bind="isBelow(item.to) ? { 'aria-current': 'true' } : {}">{{ item.label }}</NuxtLink>
            </li>
          </ul>
        </nav>
      </div>
    </div>
    <main id="main" class="mx-auto max-w-[96rem] px-4 pb-14 pt-6 sm:px-7">
      <slot />
    </main>
  </div>
</template>
