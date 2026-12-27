<script setup lang="ts">
import type { Room } from '~/api/types';

/** A room with its chairs, and when classes use it. */
definePageMeta({ layout: 'admin' });

const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { hasMany } = useSchools();
const { terms, currentTerm } = useTerms();

/** Not chosen: the API takes the current one. */
const chosenTerm = ref('');
const term = computed({
  get: () => chosenTerm.value || currentTerm.value?.uuid || '',
  set: (uuid) => {
    chosenTerm.value = uuid;
  },
});
const termItems = computed(() => terms.value.map(({ uuid, name, is_open }) => ({ value: uuid, label: name, detail: is_open ? undefined : 'Closed' })));

const url = `/api/rooms/${useRoute().params.uuid}`;
const { data: room, error, status, refresh } = useAsyncData(`${url}/plan`, () => loadData<Room>(url, chosenTerm.value ? { term: chosenTerm.value } : {}), { lazy: true, watch: [chosenTerm] });
useSeoMeta({ title: () => `${room.value?.name ?? 'Room'} | ENJ Universal Skills Development Institute` });

const { stopping, stop, toggle } = useActive<Room>('/api/rooms', ({ name }) => name, refresh);
const hours = computed(() => weeklyHours(room.value?.times ?? []));
</script>

<template>
  <div>
    <NuxtLink :to="hasMany ? roomsPath(room?.school.uuid) : roomsPath()" class="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="left" class="!size-3.5" />{{ hasMany && room ? `Rooms of ${room.school.name}` : 'Rooms' }}</NuxtLink>
    <AppLoad :data="room" :error="error" what="this room" class="mt-2" @retry="refresh()">
      <template v-if="room">
        <header class="mt-1 flex flex-wrap items-start gap-x-6 gap-y-4">
          <div class="min-w-0 flex-1 basis-72">
            <h1 class="text-balance break-words text-2xl font-semibold leading-tight">{{ room.name }}<span v-if="!room.is_active" class="ml-3 rounded-full bg-app-raised px-3 py-1 align-middle text-xs font-medium text-app-muted">Inactive</span></h1>
            <p class="mt-1.5 break-words text-app-muted">{{ [floorText(room.floor), counted(room.chairs.length, 'chair', 'chairs')].filter(Boolean).join(', ') }}</p>
          </div>
          <div v-if="isAdmin" class="flex flex-wrap gap-2.5">
            <button type="button" class="app-button gap-2 !px-5" @click="toggle(room)"><AppIcon :name="room.is_active ? 'archive' : 'undo'" class="!size-4" />{{ room.is_active ? 'Make inactive' : 'Make active' }}</button>
            <NuxtLink :to="roomPath(room.uuid, 'edit')" class="app-button gap-2 !px-5"><AppIcon name="edit" class="!size-4" />Edit</NuxtLink>
          </div>
        </header>

        <section aria-labelledby="chairs" class="app-card mt-6 sm:p-6">
          <h2 id="chairs" class="text-lg font-semibold">Chairs</h2>
          <RoomPlan look :rows="room.rows_count" :columns="room.columns_count" :chairs="room.chairs" :label="`Plan of ${room.name}: ${counted(room.chairs.length, 'chair', 'chairs')} in ${counted(room.rows_count, 'row', 'rows')}, numbered from the front left`" class="mt-4" />
        </section>

        <section aria-labelledby="times" class="app-card mt-5 sm:p-6" :aria-busy="status === 'pending'">
          <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <div>
              <h2 id="times" class="text-lg font-semibold">Timetable</h2>
              <p class="mt-0.5 text-sm text-app-muted">{{ hours ? `Used ${hours} a week` : 'No class uses this room in this term.' }}</p>
            </div>
            <AppCombobox v-if="termItems.length" v-model="term" label="Term" placeholder="Choose a term" :items="termItems" :search="termItems.length > 8" class="w-full sm:w-60" />
          </div>
          <AppTimetable v-if="room.times.length" :classes="roomClasses(room.times)" class="mt-5 transition-opacity" :class="status === 'pending' ? 'opacity-60' : ''" />
        </section>
      </template>
    </AppLoad>

    <RoomStop v-if="stopping" :name="stopping.name" :action="stop" @close="stopping = undefined" />
  </div>
</template>
