<script setup lang="ts">
import type { School } from '~/api/types';
import enjLogo from '~/assets/images/enj-logo.png';

const props = defineProps<{ school: School; /** Only to look at, while the school is being added. */ preview?: boolean }>();
defineEmits<{ /** At the first step where something is missing, if anything is. */ edit: [step?: number]; /** Show it on the map. */ where: []; /** Makes it inactive, or active again. */ toggle: [] }>();

const status = computed(() => SCHOOL_STATUSES.find(({ value }) => value === props.school.status)?.label);
const STATUS_COLORS = { active: 'bg-primary-600 text-white', opening_soon: 'bg-accent-400 text-secondary-900', inactive: 'bg-app-raised text-app-ink' };
const isInactive = computed(() => props.school.status === 'inactive');
const levels = computed(() => SCHOOL_LEVELS.filter(({ value }) => props.school.levels.includes(value)));
const logo = computed(() => (props.school.uses_enj_logo ? enjLogo : props.school.logo_url));
const pin = computed(() => schoolPin(props.school));
const address = computed(() => addressText(props.school));
/** Asked for new schools, so one from before can miss them. */
const missing = computed(() => [!levels.value.length && 'levels', !props.school.barangay && 'barangay'].filter(Boolean).join(' and '));

const facts = computed(() => {
  const { personels_count, classes_count, floors_count, rooms_count, floor_area } = props.school;
  return [['Staff', personels_count], ['Classes', classes_count], ['Floors', floors_count], ['Classrooms', rooms_count], ['Square meters', floor_area]]
    .filter((fact): fact is [string, number] => typeof fact[1] === 'number');
});
const filled = computed(() => (props.school.capacity ? Math.min(100, (props.school.students_count / props.school.capacity) * 100) : 0));
const isFull = computed(() => !!props.school.capacity && props.school.students_count >= props.school.capacity);
</script>

<template>
  <article class="flex flex-col overflow-hidden rounded-xl" :class="preview ? 'bg-app-bg' : 'bg-app-card'">
    <div class="relative">
      <SchoolPicture :name="school.name" :pin="pin" :class="isInactive ? 'opacity-60 grayscale' : ''" />
      <p class="absolute left-4 top-4 rounded-full px-3 py-1 text-xs font-semibold" :class="STATUS_COLORS[school.status]">{{ status }}</p>
    </div>

    <div class="flex flex-1 flex-col px-5 pb-5">
      <div class="flex items-start justify-between gap-3">
        <span class="relative -mt-10 grid size-20 shrink-0 place-items-center rounded-full p-1.5" :class="preview ? 'bg-app-bg' : 'bg-app-card'">
          <img v-if="logo" :src="logo" alt="" loading="lazy" class="size-full rounded-full object-contain" />
          <AppIcon v-else name="school" class="!size-8 text-app-muted" />
        </span>
        <div v-if="!preview" class="-mr-2 mt-1 flex gap-1">
          <NuxtLink :to="roomsPath(school.uuid)" class="app-icon-button" title="Rooms" :aria-label="`Rooms of ${school.name}`"><AppIcon name="door" class="!size-4" /></NuxtLink>
          <button type="button" class="app-icon-button" title="Edit" :aria-label="`Edit ${school.name}`" @click="$emit('edit')"><AppIcon name="edit" class="!size-4" /></button>
          <button type="button" class="app-icon-button" :title="isInactive ? 'Make active' : 'Make inactive'" :aria-label="`Make ${school.name} ${isInactive ? 'active' : 'inactive'}`" @click="$emit('toggle')"><AppIcon :name="isInactive ? 'undo' : 'archive'" class="!size-4" /></button>
        </div>
      </div>

      <component :is="preview ? 'p' : 'h2'" class="mt-2 break-words text-lg font-semibold leading-snug" :class="school.name ? '' : 'text-app-muted'">{{ school.name || 'School name' }}</component>
      <p class="break-words text-sm text-app-muted">{{ school.code || 'School code' }}</p>
      <ul v-if="levels.length" aria-label="Levels" class="mt-3 flex flex-wrap gap-1.5">
        <li v-for="level in levels" :key="level.value" class="rounded-md bg-app-raised px-2.5 py-1 text-xs font-medium">{{ level.label }}</li>
      </ul>

      <ul class="mt-4 space-y-2 text-sm">
        <li v-if="address" class="flex gap-2.5"><AppIcon name="pin" class="mt-0.5 !size-4 text-app-link" /><span v-if="preview" class="min-w-0 break-words">{{ address }}</span><button v-else type="button" class="min-w-0 break-words text-left underline-offset-4 hover:underline" :aria-label="`Show ${address} on the map`" @click="$emit('where')">{{ address }}</button></li>
        <li v-if="school.phone" class="flex gap-2.5"><AppIcon name="phone" class="mt-0.5 !size-4 text-app-link" /><a :href="`tel:${school.phone}`" class="underline-offset-4 hover:underline">{{ showPhone(school.phone) }}</a></li>
        <li v-if="school.email" class="flex gap-2.5"><AppIcon name="mail" class="mt-0.5 !size-4 text-app-link" /><a :href="`mailto:${school.email}`" class="min-w-0 break-words underline-offset-4 hover:underline">{{ school.email }}</a></li>
        <li v-if="school.head" class="flex gap-2.5"><AppIcon name="user" class="mt-0.5 !size-4 text-app-link" /><span class="min-w-0 break-words">{{ school.head.name }}, branch head</span></li>
      </ul>
      <p v-if="missing && !preview" class="mt-3 flex gap-2.5 text-sm text-app-muted"><AppIcon name="warning" class="mt-0.5 !size-4" /><span>Still missing: {{ missing }}. <button type="button" class="font-medium text-app-link underline underline-offset-4" :aria-label="`Fill in the ${missing} of ${school.name}`" @click="$emit('edit', levels.length ? 2 : 1)">Fill in</button></span></p>

      <!-- At the bottom, so cards next to each other line up. -->
      <div v-if="!preview" class="mt-auto pt-5">
        <div class="flex items-baseline justify-between gap-3 text-sm">
          <p><span class="text-base font-semibold tabular-nums">{{ school.students_count.toLocaleString('en-US') }}</span> <span class="text-app-muted">{{ school.capacity ? `of ${school.capacity.toLocaleString('en-US')} students` : school.students_count === 1 ? 'student' : 'students' }}</span></p>
          <p v-if="school.capacity" class="text-app-muted">{{ isFull ? 'Full' : `${(school.capacity - school.students_count).toLocaleString('en-US')} places left` }}</p>
        </div>
        <div v-if="school.capacity" class="mt-2 h-2 overflow-hidden rounded-full bg-app-raised" aria-hidden="true"><div class="h-full rounded-full" :class="isFull ? 'bg-accent-500' : 'bg-primary-500'" :style="{ width: `${filled}%` }" /></div>
        <dl class="mt-5 flex flex-wrap gap-x-7 gap-y-3 border-t border-app-line pt-4">
          <div v-for="[label, value] in facts" :key="label" class="flex flex-col-reverse">
            <dt class="text-xs text-app-muted">{{ label }}</dt>
            <dd class="font-semibold tabular-nums">{{ value.toLocaleString('en-US') }}</dd>
          </div>
        </dl>
      </div>
    </div>
  </article>
</template>
