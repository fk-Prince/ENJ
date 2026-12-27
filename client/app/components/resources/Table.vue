<script setup lang="ts">
import type { StoredFile } from '~/api/types';

const props = defineProps<{ items: StoredFile[]; selectable?: boolean; empty: string; noCourse: string }>();
const emit = defineEmits<{ remove: [ids: string[]]; problem: [text: string] }>();
defineSlots<{ action?: (props: { item: StoredFile }) => unknown }>();

const today = useToday();
const query = ref('');
const selected = ref<string[]>([]);

const extension = (item: StoredFile) => (item.name.includes('.') ? item.name.split('.').pop()! : 'file').slice(0, 4).toUpperCase();
const added = (item: StoredFile) => {
  const day = schoolDate(item.added_at);
  if (day === today.value) return 'Today';
  const sameYear = day.slice(0, 4) === today.value.slice(0, 4);
  return formatDate(day, { month: 'short', day: 'numeric', ...(sameYear ? {} : { year: 'numeric' }) });
};

const shown = computed(() => {
  const text = query.value.trim().toLowerCase();
  return props.items.filter((item) => `${item.name} ${item.course?.title ?? ''}`.toLowerCase().includes(text));
});

// Only files that are both listed and ticked count, so a hidden file can never be removed by accident.
const chosen = computed(() => shown.value.filter((item) => selected.value.includes(item.uuid)));
const allChosen = computed(() => shown.value.length > 0 && chosen.value.length === shown.value.length);

const toggleAll = () => {
  selected.value = allChosen.value ? [] : shown.value.map((item) => item.uuid);
};
const removeChosen = () => {
  emit('remove', chosen.value.map((item) => item.uuid));
  selected.value = [];
};
const downloading = ref(false);
const download = async (items: StoredFile[]) => {
  if (downloading.value) return;
  downloading.value = true;
  emit('problem', '');
  try {
    for (const item of items) await downloadFile(item);
  } catch {
    emit('problem', "The download didn't work. Please try again.");
  } finally {
    downloading.value = false;
  }
};
</script>

<template>
  <div class="overflow-hidden rounded-xl bg-app-card">
    <div class="flex min-h-[4.75rem] flex-wrap items-center gap-3 px-4 py-4 sm:px-6">
      <AppSearch v-model="query" label="Find a file" placeholder="Find a file" class="w-full sm:w-80" />
      <div v-if="chosen.length" class="flex flex-wrap items-center gap-2 sm:ml-auto">
        <span class="mr-2 text-sm">{{ chosen.length }} selected</span>
        <button type="button" class="app-button" :disabled="downloading" @click="download(chosen)">{{ downloading ? 'Downloading…' : 'Download' }}</button>
        <button type="button" class="app-button" @click="removeChosen">Remove</button>
      </div>
    </div>

    <table v-if="shown.length" class="w-full table-fixed text-left">
      <thead class="border-y border-app-line text-sm text-app-muted" :class="selectable ? '' : 'max-sm:hidden'">
        <tr>
          <th v-if="selectable" scope="col" class="w-12 pl-4 sm:w-14 sm:pl-6">
            <label class="grid size-11 cursor-pointer place-items-center -ml-3"><input type="checkbox" class="app-check" aria-label="Select all files" :checked="allChosen" :indeterminate="chosen.length > 0 && !allChosen" @change="toggleAll" /></label>
          </th>
          <th scope="col" class="h-11 font-medium" :class="selectable ? 'pl-2' : 'pl-4 sm:pl-6'">Name</th>
          <th scope="col" class="hidden w-56 font-medium xl:table-cell">Course</th>
          <th scope="col" class="hidden w-28 font-medium md:table-cell">Added</th>
          <th scope="col" class="hidden w-28 pr-6 text-right font-medium sm:table-cell">Size</th>
          <th v-if="$slots.action" scope="col" class="hidden w-44 sm:table-cell lg:w-64"><span class="sr-only">Action</span></th>
        </tr>
      </thead>
      <tbody class="divide-y divide-app-line max-sm:border-t max-sm:border-app-line">
        <tr v-for="item in shown" :key="item.uuid" class="transition-colors" :class="selectable && selected.includes(item.uuid) ? 'bg-app-raised' : ''">
          <td v-if="selectable" class="pl-4 sm:pl-6">
            <label class="grid size-11 cursor-pointer place-items-center -ml-3"><input v-model="selected" type="checkbox" :value="item.uuid" class="app-check" :aria-label="`Select ${item.name}`" /></label>
          </td>
          <td class="py-3 pr-3" :class="selectable ? 'pl-2' : 'pl-4 sm:pl-6'">
            <div class="flex items-center gap-4">
              <span class="grid h-11 w-10 shrink-0 place-items-center rounded-md rounded-tr-2xl text-xs font-semibold bg-primary-600 text-white" aria-hidden="true">{{ extension(item) }}</span>
              <span class="min-w-0">
                <button type="button" class="block min-h-8 max-w-full break-words text-left font-medium underline-offset-4 hover:underline" :title="`Download ${item.name}`" @click="download([item])">{{ item.name }}</button>
                <span class="mt-0.5 block text-sm text-app-muted xl:hidden">{{ item.course?.title ?? noCourse }}</span>
                <!-- On a phone the buttons go under the name, so long names keep their space. -->
                <span v-if="$slots.action" class="-ml-1 mt-2 block sm:hidden [&>div]:justify-start"><slot name="action" :item="item" /></span>
              </span>
            </div>
          </td>
          <td class="hidden pr-4 text-[0.9375rem] text-app-muted xl:table-cell">{{ item.course?.title ?? noCourse }}</td>
          <td class="hidden text-[0.9375rem] tabular-nums text-app-muted md:table-cell">{{ added(item) }}</td>
          <td class="hidden pr-6 text-right text-[0.9375rem] tabular-nums text-app-muted sm:table-cell">{{ fileSize(item.size_bytes) }}</td>
          <td v-if="$slots.action" class="hidden pr-6 text-right sm:table-cell"><slot name="action" :item="item" /></td>
        </tr>
      </tbody>
    </table>
    <p v-else class="border-t border-app-line px-4 py-8 text-app-muted sm:px-6">
      {{ query ? 'No files match. Try part of the file name or the course.' : empty }}
    </p>
  </div>
</template>
