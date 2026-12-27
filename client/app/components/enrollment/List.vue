<script setup lang="ts" generic="T extends { uuid: string }">
import type { Page } from '~/composables/usePagedList';

/** Rows to tick, for students and for classes. What is ticked stays when the list changes, and can be shown alone. */
const props = defineProps<{
  data?: Page<T>;
  error: unknown;
  loading: boolean;
  what: string;
  /** Only to look at. */
  readOnly: boolean;
  selectAll?: boolean;
  /** Why a row can't be ticked now, or nothing. What is ticked can always be unticked. */
  blocked?: (item: T) => string;
}>();
defineEmits<{ retry: []; more: [] }>();
defineSlots<{ default: (props: { item: T }) => unknown; extra?: (props: { item: T }) => unknown; empty: () => unknown }>();
const chosen = defineModel<T[]>({ required: true });

const onlyChosen = ref(false);
watch([() => props.data, () => !chosen.value.length], () => {
  onlyChosen.value = false;
});
const rows = computed(() => (onlyChosen.value ? chosen.value : props.data?.data ?? []));

const ids = computed(() => new Set(chosen.value.map((item) => item.uuid)));
const toggle = (item: T) => {
  chosen.value = ids.value.has(item.uuid) ? chosen.value.filter((one) => one.uuid !== item.uuid) : [...chosen.value, item];
};
const ticked = computed(() => rows.value.filter((item) => ids.value.has(item.uuid)).length);
const reasonOf = (item: T) => (props.readOnly || ids.value.has(item.uuid) ? '' : props.blocked?.(item) ?? '');
const allTicked = computed(() => ticked.value > 0 && ticked.value === rows.value.length);
const toggleAll = () => {
  const shown = new Set(rows.value.map((item) => item.uuid));
  chosen.value = allTicked.value ? chosen.value.filter((item) => !shown.has(item.uuid)) : [...chosen.value, ...rows.value.filter((item) => !ids.value.has(item.uuid))];
};
</script>

<template>
  <div>
    <div class="flex min-h-[3.25rem] flex-wrap items-center gap-x-5 border-t border-app-line px-4 py-1 text-sm sm:px-5">
      <label v-if="selectAll && !readOnly && !onlyChosen && rows.length" class="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" class="app-check" :checked="allTicked" :indeterminate="ticked > 0 && !allTicked" @change="toggleAll" />Select all {{ rows.length }} shown</label>
      <span v-else-if="onlyChosen">{{ chosen.length }} selected</span>
      <span v-else-if="data" class="text-app-muted">{{ data.meta.total.toLocaleString('en-US') }} found</span>
      <span v-if="chosen.length" class="ml-auto flex gap-x-5">
        <button type="button" class="min-h-11 font-medium text-app-link underline underline-offset-4" @click="onlyChosen = !onlyChosen">{{ onlyChosen ? 'Back to the list' : `See ${chosen.length} selected` }}</button>
        <button type="button" class="min-h-11 font-medium text-app-link underline underline-offset-4" @click="chosen = []">Clear</button>
      </span>
    </div>

    <AppLoad :data="data || onlyChosen" :error="error" :what="what" class="border-t border-app-line px-4 sm:px-5" @retry="$emit('retry')">
      <ul v-if="rows.length" class="max-h-[60dvh] divide-y divide-app-line overflow-y-auto border-t border-app-line transition-opacity" :class="loading && !onlyChosen ? 'opacity-60' : ''" :aria-busy="loading">
        <li v-for="item in rows" :key="item.uuid" class="transition-colors" :class="ids.has(item.uuid) ? 'bg-app-raised' : ''">
          <component :is="readOnly ? 'div' : 'label'" class="flex items-start gap-3 px-4 py-3 sm:px-5" :class="readOnly ? '' : reasonOf(item) ? 'cursor-not-allowed text-app-muted' : 'cursor-pointer hover:bg-app-raised'">
            <input v-if="!readOnly" type="checkbox" class="app-check mt-1 disabled:cursor-not-allowed disabled:opacity-60" :checked="ids.has(item.uuid)" :disabled="!!reasonOf(item)" @change="toggle(item)" />
            <span class="min-w-0 flex-1"><slot :item="item" /><span v-if="reasonOf(item)" class="mt-0.5 block text-pretty text-sm">{{ reasonOf(item) }}</span></span>
          </component>
          <slot name="extra" :item="item" />
        </li>
        <li v-if="data && !onlyChosen && data.meta.current_page < data.meta.last_page" class="flex flex-wrap items-center gap-x-4 px-4 py-3 text-sm text-app-muted sm:px-5">
          <button type="button" class="app-button text-app-ink" :disabled="loading" @click="$emit('more')">{{ loading ? 'Loading…' : 'Load more' }}</button>
          {{ data.data.length }} of {{ data.meta.total.toLocaleString('en-US') }}
        </li>
      </ul>
      <div v-else class="border-t border-app-line px-4 py-6 text-app-muted sm:px-5"><slot name="empty" /></div>
      <p v-if="data && error" role="alert" class="border-t border-app-line px-4 py-3 text-sm text-app-danger sm:px-5">{{ errorText(error) }}</p>
    </AppLoad>
  </div>
</template>
