<script setup lang="ts" generic="T extends string">
/** Tabs inside a page. The part they switch needs role="tabpanel" and the id in `panel`. */
const model = defineModel<T>({ required: true });
const props = defineProps<{ tabs: { id: T; label: string; count?: number }[]; label: string; panel: string }>();

const buttons = ref<HTMLButtonElement[]>([]);
const move = (step: number) => {
  const index = (props.tabs.findIndex((tab) => tab.id === model.value) + step + props.tabs.length) % props.tabs.length;
  model.value = props.tabs[index]!.id;
  buttons.value[index]?.focus();
};

// The green pill slides to the tab that is chosen, also when the computer asks for less motion: it is small and shows what changed. Until it is measured, the tab has the color itself.
const place = ref<{ left: number; width: number }>();
const canSlide = ref(false);
const measure = () => {
  const button = buttons.value[props.tabs.findIndex((tab) => tab.id === model.value)];
  place.value = button?.offsetWidth ? { left: button.offsetLeft, width: button.offsetWidth } : undefined;
};
const list = ref<HTMLElement>();
/** On a phone the chosen tab could be off the screen. */
const showCurrent = () => {
  if (list.value && place.value) list.value.scrollLeft = place.value.left - (list.value.clientWidth - place.value.width) / 2;
};
watch(() => [model.value, props.tabs], async () => {
  await nextTick();
  measure();
}, { deep: true });
watch(model, showCurrent, { flush: 'post' });
let resize: ResizeObserver | undefined;
onMounted(() => {
  measure();
  showCurrent();
  resize = new ResizeObserver(measure);
  resize.observe(list.value!);
  // Only from here on, so it doesn't slide in when the page opens.
  requestAnimationFrame(() => requestAnimationFrame(() => { canSlide.value = true; }));
});
onBeforeUnmount(() => resize?.disconnect());
</script>

<template>
  <div ref="list" role="tablist" :aria-label="label" class="relative inline-flex max-w-full overflow-x-auto rounded-full bg-app-card p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" @keydown.left.prevent="move(-1)" @keydown.right.prevent="move(1)">
    <span v-if="place" aria-hidden="true" class="absolute inset-y-1 left-0 rounded-full bg-primary-600" :class="canSlide ? 'transition-[transform,width] duration-300 ease-out-expo' : ''" :style="{ width: `${place.width}px`, transform: `translateX(${place.left}px)` }" />
    <button
      v-for="tab in tabs"
      :id="`tab-${tab.id}`"
      :key="tab.id"
      ref="buttons"
      type="button"
      role="tab"
      class="app-tab relative shrink-0"
      :class="place ? 'aria-selected:!bg-transparent' : ''"
      :aria-selected="tab.id === model"
      :tabindex="tab.id === model ? 0 : -1"
      :aria-controls="panel"
      @click="model = tab.id"
    >
      {{ tab.label }}
      <span v-if="tab.count !== undefined" class="grid h-6 min-w-6 place-items-center rounded-full px-1.5 text-xs font-semibold tabular-nums transition-colors duration-200" :class="tab.id === model ? 'bg-white text-primary-700' : 'bg-app-raised text-app-ink'">{{ tab.count }}</span>
    </button>
  </div>
</template>
