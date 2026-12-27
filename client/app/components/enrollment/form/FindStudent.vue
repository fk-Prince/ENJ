<script setup lang="ts">
import type { StudentRecord } from '~/api/types';

/** Finds someone who was a student here before, by student number or name. */
const props = defineProps<{ error?: string }>();
const emit = defineEmits<{ choose: [record: StudentRecord] }>();

const id = useId();
const field = ref<HTMLInputElement>();
const search = ref('');
const text = computed(() => search.value.trim());
const found = shallowRef<StudentRecord[]>([]);
/** From typing until the answer is there. */
const isSearching = ref(false);
const failure = ref('');
const active = ref(0);
const problem = useFieldError(() => props.error, () => search.value);

let latest = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
const load = async () => {
  const mine = ++latest;
  isSearching.value = true;
  failure.value = '';
  try {
    const { data } = await apiRequest<{ data: StudentRecord[] }>('/api/enrollment/records', 'GET', { search: text.value });
    if (mine !== latest) return;
    found.value = data;
    active.value = 0;
  } catch (error) {
    if (mine !== latest) return;
    found.value = [];
    failure.value = errorText(error);
  }
  isSearching.value = false;
};
watch(text, (now) => {
  clearTimeout(timer);
  // An answer that is still on its way is for the old text.
  latest++;
  failure.value = '';
  isSearching.value = !!now;
  if (now) timer = setTimeout(load, 250);
  else found.value = [];
});
onBeforeUnmount(() => {
  clearTimeout(timer);
  latest++;
});

const onKey = (event: KeyboardEvent) => {
  // Enter chooses someone, it doesn't send the form. Not from an older list.
  if (event.key === 'Enter') {
    event.preventDefault();
    const record = found.value[active.value];
    if (record && !isSearching.value) emit('choose', record);
    return;
  }
  const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
  if (!step || !found.value.length) return;
  event.preventDefault();
  active.value = Math.min(Math.max(active.value + step, 0), found.value.length - 1);
  void nextTick(() => document.getElementById(`${id}-option-${active.value}`)?.scrollIntoView({ block: 'nearest' }));
};
const status = computed(() => {
  if (!text.value || failure.value) return '';
  if (isSearching.value) return 'Searching…';
  return found.value.length ? `${counted(found.value.length, 'student', 'students')} found` : 'No student found. Check the number, or try part of the name.';
});
defineExpose({ focus: () => field.value?.focus() });
</script>

<template>
  <div class="max-w-2xl">
    <label :for="id" class="app-label">Student number or name<span class="ml-0.5 text-app-danger" aria-hidden="true">*</span></label>
    <div class="relative mt-1.5">
      <AppIcon name="search" class="pointer-events-none absolute left-3.5 top-1/2 !size-4 -translate-y-1/2 text-app-muted" />
      <input
        :id="id" ref="field" v-model="search" type="text" role="combobox" autocomplete="off" spellcheck="false" maxlength="100" required placeholder="Search for a student"
        aria-autocomplete="list" :aria-expanded="!!found.length" :aria-controls="`${id}-list`" :aria-activedescendant="found.length ? `${id}-option-${active}` : undefined"
        :aria-invalid="!!problem" :aria-describedby="problem ? `${id}-note` : undefined" class="app-input !mt-0 !pl-10" :class="problem ? '!border-app-danger' : ''" @keydown="onKey"
      />
    </div>
    <p v-if="problem" :id="`${id}-note`" class="mt-1.5 text-xs text-app-danger">{{ problem }}</p>
    <ul v-show="found.length" :id="`${id}-list`" role="listbox" aria-label="Students" class="mt-2 max-h-80 overflow-y-auto rounded-lg border-[1.5px] border-app-line py-1 text-sm" :class="isSearching ? 'opacity-60' : ''">
      <li
        v-for="(record, index) in found" :id="`${id}-option-${index}`" :key="record.uuid" role="option" :aria-selected="index === active"
        class="min-h-11 cursor-pointer px-4 py-2" :class="index === active ? 'bg-app-raised' : ''"
        @pointermove="active = index" @mousedown.prevent @click="$emit('choose', record)"
      >
        <span class="block break-words font-medium">{{ record.name }}</span>
        <span class="block break-words text-app-muted">{{ [record.student_number, yearLevelText(record.level, record.year_level) || levelLabel(record.level), record.school.name, record.is_active ? '' : 'inactive account'].filter(Boolean).join(', ') }}</span>
      </li>
    </ul>
    <p role="status" class="mt-2 text-sm text-app-muted" :class="found.length || !status ? 'sr-only' : ''">{{ status }}</p>
    <div v-if="failure" role="alert" class="mt-1 flex flex-wrap items-center gap-x-4 text-sm text-app-danger">
      {{ failure }}
      <button type="button" class="min-h-11 font-medium text-app-link underline underline-offset-4" @click="load">Try again</button>
    </div>
  </div>
</template>
