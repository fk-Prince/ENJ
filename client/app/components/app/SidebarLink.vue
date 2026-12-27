<script setup lang="ts">
import type { NavItem } from '~/utils/appNav';

const props = defineProps<{ item: NavItem }>();
const emit = defineEmits<{ navigate: [] }>();

const route = useRoute();
const { linkTo } = useSite();
const isInside = computed(() => props.item.to !== '/admin' && route.path.startsWith(`${props.item.to}/`));

const root = ref<HTMLElement>();
const flyout = ref<HTMLElement>();

// Pointing at an item with sub-pages opens them beside the sidebar. Without a mouse,
// the link opens the page itself, which lists the same sub-pages as tabs.
const show = (event: PointerEvent) => {
  const panel = flyout.value;
  if (!panel || !root.value || event.pointerType !== 'mouse') return;
  panel.showPopover();
  const link = root.value.getBoundingClientRect();
  panel.style.left = `${Math.min(link.right, window.innerWidth - panel.offsetWidth - 8)}px`;
  panel.style.top = `${Math.min(link.top, window.innerHeight - panel.offsetHeight - 12)}px`;
};
const hide = () => {
  if (flyout.value?.matches(':popover-open')) flyout.value.hidePopover();
};
const go = () => {
  hide();
  emit('navigate');
};
</script>

<template>
  <div ref="root" :class="item.starts ? 'mt-2.5 border-t border-white/10 pt-2.5 [@media(max-height:760px)]:mt-1.5 [@media(max-height:760px)]:pt-1.5' : ''" @pointerenter="show" @pointerleave="hide" @keydown.esc="hide">
    <NuxtLink
      :to="linkTo(item.to)"
      class="group flex min-h-11 items-center gap-3.5 rounded-md px-4 text-[0.9375rem] font-medium text-secondary-100 transition-colors hover:bg-white/10 hover:text-white lg:min-h-9 lg:[@media(max-height:760px)]:min-h-8"
      active-class="is-open !bg-primary-600 !text-white"
      :class="isInside ? 'is-open !bg-primary-600 !text-white' : ''"
      @click="go"
    >
      <AppIcon :name="item.icon" class="text-secondary-300 transition-colors group-hover:text-white group-[.is-open]:text-accent-300" />
      {{ item.label }}
      <AppIcon v-if="item.tabs || item.courses" name="right" class="ml-auto !size-3.5" />
    </NuxtLink>
    <div v-if="item.tabs || item.courses" ref="flyout" popover="manual" class="sidebar-flyout fixed inset-auto m-0 bg-transparent pl-4 text-app-ink">
      <AppCoursesFlyout v-if="item.courses" @navigate="go" />
      <!-- Two columns, with the last sub-page in the bar at the bottom -->
      <ul v-else class="grid w-[30rem] max-w-[calc(100vw-2rem)] grid-cols-2 overflow-hidden rounded-xl border border-app-line bg-app-card shadow-[0_12px_32px_rgb(8_30_54/0.3)]">
        <li v-for="tab in item.tabs" :key="tab.id" class="p-2 last:col-span-2 last:border-t last:border-app-line last:bg-app-raised [&:not(:last-child)]:pb-1">
          <NuxtLink :to="{ path: item.to, query: { tab: tab.id } }" class="flex min-h-12 items-center gap-3.5 rounded-lg px-4 font-medium transition-colors hover:bg-app-ink/10" @click="go">
            <AppIcon :name="tab.icon" class="text-app-link" />
            {{ tab.label }}
          </NuxtLink>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.sidebar-flyout:popover-open {
  animation: flyout 160ms ease-out;
}

@keyframes flyout {
  from {
    opacity: 0;
  }
}
</style>
