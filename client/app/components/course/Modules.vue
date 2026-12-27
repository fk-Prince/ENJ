<script setup lang="ts">
import type { CourseDetails, Lesson } from '~/api/types';

const props = defineProps<{ course: CourseDetails; canManage: boolean; isAdmin: boolean }>();
defineEmits<{ add: [module: string]; edit: [module: Lesson | null]; remove: [module: Lesson] }>();

const groups = computed(() => moduleGroups(props.course));

/** Which modules are open stays the same after opening a section and coming back. */
const open = useState<string[]>(`open-modules-${props.course.uuid}`, () => {
  const current = groups.value.find((group) => group.items.some((item) => !isDone(item)));
  return current ? [current.module.uuid] : [];
});
const setOpen = (id: string, value: boolean) => {
  open.value = value ? [...open.value, id] : open.value.filter((item) => item !== id);
};
// Show what was just added.
watch(groups, (now, before) => {
  const grown = now.filter((group) => group.items.length > (before.find((one) => one.module.uuid === group.module.uuid)?.items.length ?? 0)).map((group) => group.module.uuid);
  open.value = [...new Set([...open.value, ...grown])];
});
const isAllOpen = computed(() => groups.value.every((group) => !group.items.length || open.value.includes(group.module.uuid)));
const toggleAll = () => {
  open.value = isAllOpen.value ? [] : groups.value.map((group) => group.module.uuid);
};
</script>

<template>
  <section aria-labelledby="modules-title">
    <div class="flex min-h-11 flex-wrap items-center gap-x-3 gap-y-2">
      <h2 id="modules-title" class="mr-auto text-lg font-semibold">Modules</h2>
      <button v-if="course.activities.length" type="button" class="app-button gap-2" @click="toggleAll"><AppIcon name="down" class="!size-3.5 transition-transform duration-200 motion-reduce:transition-none" :class="isAllOpen ? 'rotate-180' : ''" />{{ isAllOpen ? 'Hide sections' : 'Show sections' }}</button>
      <button v-if="isAdmin" type="button" class="app-button gap-2" @click="$emit('edit', null)"><AppIcon name="plus" class="!size-4" />Add module</button>
    </div>
    <ul v-if="groups.length" class="mt-4 space-y-5">
      <li v-for="group in groups" :key="group.module.uuid">
        <CourseModule :open="open.includes(group.module.uuid)" :group="group" :course="course" :can-manage="canManage" :is-admin="isAdmin" @update:open="setOpen(group.module.uuid, $event)" @add="$emit('add', $event)" @edit="$emit('edit', $event)" @remove="$emit('remove', $event)" />
      </li>
    </ul>
    <p v-else class="app-card mt-3 text-app-muted">{{ isAdmin ? 'No modules yet. Use Add module to make the first one, then add handouts and activities to it.' : canManage ? 'No modules yet. An admin adds them, then you can add handouts and activities and give them to your class.' : 'No modules yet.' }}</p>
  </section>
</template>
