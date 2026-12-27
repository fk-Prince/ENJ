<script setup lang="ts">
import type { CourseDetails, Lesson } from '~/api/types';

/** One module: a picture, how far the student is, and its sections when it is open. */
const props = defineProps<{ group: ModuleGroup; course: CourseDetails; canManage: boolean; isAdmin: boolean }>();
defineEmits<{ add: [module: string]; edit: [module: Lesson]; remove: [module: Lesson] }>();
const isOpen = defineModel<boolean>('open', { required: true });

const id = useId();
const user = useUser();
const items = computed(() => props.group.items);
const done = computed(() => items.value.filter(isDone).length);
const percent = computed(() => percentOf(done.value, items.value.length));
const next = computed(() => items.value.find((item) => !isDone(item)) ?? items.value[0]);
const action = computed(() => (percent.value === 100 ? 'Review' : items.value.some((item) => isDone(item) || item.is_opened) ? 'Resume' : 'Start'));
const count = computed(() => `${items.value.length} ${items.value.length === 1 ? 'section' : 'sections'}`);
const cover = computed(() => ({ ...props.course, cover_url: props.group.module.cover_url ?? props.course.cover_url }));
</script>

<template>
  <article class="overflow-hidden rounded-xl bg-app-card">
    <div class="flex gap-4 p-4 sm:gap-7 sm:p-5">
      <CourseCover :course="cover" class="h-28 w-24 shrink-0 rounded-lg sm:h-36 sm:w-56" />
      <div class="flex min-w-0 flex-1 flex-col gap-3">
        <div class="flex items-start gap-1">
          <h3 class="min-w-0 flex-1 text-balance break-words font-semibold leading-snug sm:pt-2 sm:text-xl">{{ group.title }}</h3>
          <template v-if="isAdmin">
            <button type="button" class="app-icon-button max-sm:hidden" :aria-label="`Edit ${group.module.title}`" @click="$emit('edit', group.module)"><AppIcon name="edit" class="!size-4" /></button>
            <button type="button" class="app-icon-button max-sm:hidden" :aria-label="`Remove ${group.module.title}`" @click="$emit('remove', group.module)"><AppIcon name="trash" class="!size-4" /></button>
          </template>
        </div>
        <div class="mt-auto flex flex-wrap items-center justify-between gap-x-4">
          <NuxtLink v-if="user?.role === 'student' && next" :to="courseLink(course, next.uuid)" class="-ml-3 inline-flex min-h-11 items-center gap-2.5 rounded-full px-3 text-[0.9375rem] font-semibold transition-colors hover:bg-app-raised" :aria-label="`${action} ${group.title}`">
            <AppRing :percent="percent" small :label="`${percent}% done`" /><span class="tabular-nums">{{ percent }}%</span>{{ action }}<AppIcon name="play" class="!size-4" />
          </NuxtLink>
          <button v-else-if="canManage" type="button" class="-ml-3 inline-flex min-h-11 items-center gap-2 rounded-full px-3 text-sm font-medium text-app-link transition-colors hover:bg-app-raised" :aria-label="`Add section to ${group.title}`" @click="$emit('add', group.module.uuid)"><AppIcon name="plus" class="!size-4" />Add section</button>
          <button v-if="items.length" type="button" class="-mr-1 ml-auto inline-flex min-h-11 items-center gap-2 rounded-full px-3 text-sm font-semibold transition-colors hover:bg-app-raised" :aria-expanded="isOpen" :aria-controls="id" :aria-label="`${count} in ${group.title}`" @click="isOpen = !isOpen">{{ count }}<AppIcon name="down" class="!size-3.5 transition-transform duration-200 motion-reduce:transition-none" :class="isOpen ? 'rotate-180' : ''" /></button>
          <span v-else class="ml-auto px-3 text-sm text-app-muted">No sections yet</span>
        </div>
      </div>
    </div>
    <div v-if="isAdmin" class="flex gap-2 px-4 pb-4 sm:hidden">
      <button type="button" class="app-button flex-1" :aria-label="`Edit ${group.module.title}`" @click="$emit('edit', group.module)">Edit</button>
      <button type="button" class="app-button flex-1" :aria-label="`Remove ${group.module.title}`" @click="$emit('remove', group.module)">Remove</button>
    </div>
    <div v-if="isOpen && items.length" :id="id" class="px-2 pb-2 sm:px-5 sm:pb-4"><CourseSections :items="items" :course="course" :label="`Sections of ${group.title}`" /></div>
  </article>
</template>
