<script setup lang="ts" generic="T extends string | number | null">
/** Dropdown with an optional search box, in the style of the Capstone combobox. Works with the arrow keys too. */
const model = defineModel<T>({ required: true });
const props = defineProps<{
  label: string;
  items: { value: T; label: string; detail?: string }[];
  placeholder?: string;
  search?: boolean;
  required?: boolean;
  disabled?: boolean;
  error?: string;
  hint?: string;
  /** The parent finds the items itself, see the `find` event. */
  remote?: boolean;
  /** Instead of "No results". */
  empty?: string;
  /** A small one inside another field, see AppPhoneInput. It shows the icon and the detail. */
  compact?: boolean;
}>();
defineSlots<{ icon?: (item: { value: T }) => unknown }>();
const emit = defineEmits<{ find: [text: string] }>();
const problem = useFieldError(() => props.error, () => model.value);

const id = useId();
const trigger = ref<HTMLButtonElement>();
const panel = ref<HTMLElement>();
const searchBox = ref<HTMLInputElement>();
const isOpen = ref(false);
const query = ref('');
const active = ref(0);
const upward = ref(false);

const selected = computed(() => props.items.find((item) => item.value === model.value));
const shown = computed(() => {
  if (props.remote) return props.items;
  const text = query.value.trim().toLowerCase();
  return props.items.filter((item) => `${item.label} ${item.detail ?? ''}`.toLowerCase().includes(text));
});
watch(query, (text) => {
  active.value = 0;
  if (props.remote) emit('find', text.trim());
});

const SPACE_NEEDED = 280;
const SEARCH_HEIGHT = 64;
const COMPACT_LIST = 300;
const place = () => {
  if (!trigger.value || !panel.value) return;
  const box = trigger.value.getBoundingClientRect();
  upward.value = window.innerHeight - box.bottom < SPACE_NEEDED && box.top > window.innerHeight - box.bottom;
  // The list gets as tall as fits, see its class.
  const space = (upward.value ? box.top : window.innerHeight - box.bottom) - 16 - (props.search ? SEARCH_HEIGHT : 0);
  panel.value.style.setProperty('--space', `${space}px`);
  const width = props.compact ? Math.min(COMPACT_LIST, window.innerWidth - 16) : box.width;
  Object.assign(panel.value.style, {
    left: `${Math.max(8, Math.min(box.left, window.innerWidth - width - 8))}px`,
    width: `${width}px`,
    top: upward.value ? 'auto' : `${box.bottom + 4}px`,
    bottom: upward.value ? `${window.innerHeight - box.top + 4}px` : 'auto',
  });
};
const scrollToActive = () => nextTick(() => panel.value?.querySelector('[data-active=true]')?.scrollIntoView({ block: 'nearest' }));

const close = (focus = true) => {
  if (!isOpen.value) return;
  isOpen.value = false;
  panel.value?.hidePopover();
  if (focus) trigger.value?.focus();
};
const open = async () => {
  if (isOpen.value || props.disabled) return;
  query.value = '';
  await nextTick();
  active.value = Math.max(props.items.findIndex((item) => item.value === model.value), 0);
  isOpen.value = true;
  // A popover is drawn above the popup form it is in.
  panel.value?.showPopover();
  place();
  searchBox.value?.focus();
  void scrollToActive();
};
const choose = (item?: { value: T }) => {
  if (!item) return;
  model.value = item.value;
  // So the form knows something changed, like with other fields.
  trigger.value?.dispatchEvent(new Event('input', { bubbles: true }));
  close();
};
const onKey = (event: KeyboardEvent) => {
  if (!isOpen.value) {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      void open();
    }
    return;
  }
  if (event.key === 'Tab') return close(false);
  const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
  if (step) active.value = Math.min(Math.max(active.value + step, 0), shown.value.length - 1);
  else if (event.key === 'Enter') choose(shown.value[active.value]);
  else if (event.key === 'Escape') close();
  else return;
  // Escape closes only the list, and Enter doesn't send the form.
  event.preventDefault();
  event.stopPropagation();
  void scrollToActive();
};

const onOutside = (event: Event) => {
  const target = event.target as Node;
  if (!trigger.value?.contains(target) && !panel.value?.contains(target)) close(false);
};
watch(isOpen, (value, _, onCleanup) => {
  if (!value) return;
  document.addEventListener('pointerdown', onOutside);
  window.addEventListener('scroll', place, true);
  window.addEventListener('resize', place);
  onCleanup(() => {
    document.removeEventListener('pointerdown', onOutside);
    window.removeEventListener('scroll', place, true);
    window.removeEventListener('resize', place);
  });
});
</script>

<template>
  <div @keydown="onKey">
    <span :id="`${id}-label`" :class="compact ? 'sr-only' : 'app-label'">{{ label }}<span v-if="required" class="ml-0.5 text-app-danger" aria-hidden="true">*</span></span>
    <button
      ref="trigger"
      type="button"
      role="combobox"
      aria-haspopup="listbox"
      class="app-input flex items-center gap-2 text-left disabled:cursor-not-allowed disabled:opacity-60"
      :class="[problem ? '!border-app-danger' : '', compact ? '!mt-0 !w-auto !rounded-r-none !border-r-0 !px-3 focus:relative' : '']"
      :disabled="disabled"
      :aria-required="required"
      :aria-invalid="!!problem"
      :aria-describedby="problem || hint ? `${id}-note` : undefined"
      :aria-expanded="isOpen"
      :aria-controls="`${id}-list`"
      :aria-activedescendant="isOpen && shown.length ? `${id}-option-${active}` : undefined"
      :aria-labelledby="`${id}-label ${id}-value`"
      @click="isOpen ? close() : open()"
    >
      <span v-if="compact && selected" :id="`${id}-value`" class="flex items-center gap-2"><slot name="icon" :value="selected.value" /><span class="sr-only">{{ selected.label }}</span><span class="tabular-nums">{{ selected.detail }}</span></span>
      <span v-else :id="`${id}-value`" class="min-w-0 flex-1 truncate" :class="selected ? '' : 'text-app-muted'">{{ selected?.label ?? placeholder ?? 'Choose one' }}</span>
      <AppIcon name="down" class="!size-4 text-app-muted transition-transform duration-200" :class="isOpen ? 'rotate-180' : ''" />
    </button>

    <div ref="panel" popover="manual" class="fixed inset-auto m-0 overflow-hidden rounded-lg border border-app-line bg-app-card p-0 text-app-ink shadow-[0_12px_32px_rgb(8_30_54/0.3)]">
      <div v-if="search" class="relative border-b border-app-line p-2">
        <AppIcon name="search" class="pointer-events-none absolute left-5 top-1/2 !size-4 -translate-y-1/2 text-app-muted" />
        <input ref="searchBox" v-model="query" type="text" autocomplete="off" :aria-label="`Search ${label.toLowerCase()}`" :aria-controls="`${id}-list`" :aria-activedescendant="shown.length ? `${id}-option-${active}` : undefined" placeholder="Search" class="app-input !mt-0 !pl-9" />
      </div>
      <ul :id="`${id}-list`" role="listbox" :aria-labelledby="`${id}-label`" class="max-h-[min(26rem,var(--space,26rem))] overflow-y-auto py-1 text-sm">
        <li
          v-for="(item, index) in shown"
          :id="`${id}-option-${index}`"
          :key="String(item.value)"
          role="option"
          class="flex min-h-10 cursor-pointer items-center gap-3 px-4 py-2"
          :class="index === active ? 'bg-app-raised' : ''"
          :data-active="index === active"
          :aria-selected="item.value === model"
          @pointermove="active = index"
          @mousedown.prevent
          @click="choose(item)"
        >
          <slot name="icon" :value="item.value" />
          <span class="min-w-0 flex-1" :class="compact ? 'flex items-baseline justify-between gap-3' : ''"><span class="block truncate" :class="item.value === model ? 'font-semibold' : ''">{{ item.label }}</span><span v-if="item.detail" class="block break-words text-xs text-app-muted" :class="compact ? 'shrink-0 tabular-nums' : ''">{{ item.detail }}</span></span>
          <AppIcon v-if="item.value === model" name="check" class="!size-4 text-app-link" />
        </li>
        <li v-if="!shown.length" role="presentation" class="px-4 py-3 text-app-muted">{{ empty || 'No results' }}</li>
      </ul>
    </div>
    <p v-if="problem" :id="`${id}-note`" class="mt-1.5 text-xs text-app-danger">{{ problem }}</p>
    <p v-else-if="hint" :id="`${id}-note`" class="mt-1.5 text-xs text-app-muted">{{ hint }}</p>
  </div>
</template>
