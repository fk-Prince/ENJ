<script setup lang="ts">
import type { Room } from '~/api/types';

/** First the schools, then the rooms of one. Who works at one school goes straight to its rooms. The office sees them, and admins change them. */
definePageMeta({ layout: 'admin' });
useSeoMeta({ title: 'Rooms | ENJ Universal Skills Development Institute' });

const route = useRoute();
const user = useUser();
const isAdmin = computed(() => isAdminRole(user.value?.role));
const { schools, hasMany, data: schoolData, error: schoolError, load } = useSchools();
const { data, error, refresh } = useApi<Room[]>('/api/rooms');
const { stopping, stop, toggle } = useActive<Room>('/api/rooms', ({ name }) => name, refresh);

const search = ref('');
/** In the address, so it is still there after looking at one room. */
const school = computed(() => (hasMany.value ? schools.value.find(({ uuid }) => isSameId(uuid, String(route.query.school ?? ''))) : schools.value[0]));
watch(() => school.value?.uuid, () => {
  search.value = '';
  shown.value = 'active';
});

const shown = ref<'active' | 'inactive'>('active');
const all = computed(() => (data.value ?? []).filter((room) => room.school.uuid === school.value?.uuid));
const found = computed(() => {
  const text = search.value.trim().toLowerCase();
  return all.value.filter((room) => `${room.name} ${floorText(room.floor)}`.toLowerCase().includes(text));
});
const inTab = (tab: typeof shown.value) => found.value.filter(({ is_active }) => is_active === (tab === 'active'));
const tabs = computed(() => ([['active', 'Active'], ['inactive', 'Inactive']] as const).map(([id, label]) => ({ id, label, count: inTab(id).length })));
const rooms = computed(() => inTab(shown.value));
/** An inactive school only while it still has rooms. */
const choices = computed(() => schools.value.flatMap(({ uuid, name, status }) => {
  const own = (data.value ?? []).filter((room) => room.school.uuid === uuid);
  if (status === 'inactive' && !own.length) return [];
  const used = own.filter(({ is_active }) => is_active);
  const chairs = used.reduce((sum, room) => sum + room.chairs.length, 0);
  return [{ uuid, name, isInactive: status === 'inactive', detail: used.length ? `${counted(used.length, 'room', 'rooms')}, ${counted(chairs, 'chair', 'chairs')}` : 'No rooms yet' }];
}));
const isReady = computed(() => !!data.value && !!schoolData.value);
const retry = () => Promise.all([refresh(), load(true)]);
const usage = (room: Room) => {
  const hours = weeklyHours(room.times);
  return hours ? `${hours} a week` : 'Not used';
};
</script>

<template>
  <div>
    <NuxtLink v-if="hasMany && school" to="/admin/rooms" class="-ml-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-medium text-app-link underline-offset-4 hover:underline"><AppIcon name="left" class="!size-3.5" />All schools</NuxtLink>
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-4">
      <div class="min-w-0">
        <h1 class="text-2xl font-semibold">Rooms</h1>
        <p v-if="isReady && (school || hasMany)" class="break-words text-app-muted">{{ school?.name ?? 'Choose a school to see its rooms.' }}</p>
      </div>
      <NuxtLink v-if="isAdmin && school && school.status !== 'inactive'" :to="`/admin/rooms/new?school=${shortId(school.uuid)}`" class="pill-primary gap-2 !px-5"><AppIcon name="plus" class="!size-4" />Add room</NuxtLink>
    </div>

    <AppLoad :data="isReady" :error="error ?? schoolError" what="rooms" class="mt-6" @retry="retry()">
      <ul v-if="hasMany && !school" class="mt-6 divide-y divide-app-line rounded-xl bg-app-card px-2 sm:px-3">
        <li v-for="item in choices" :key="item.uuid" class="py-1.5">
          <NuxtLink :to="roomsPath(item.uuid)" class="flex min-h-14 items-center gap-4 rounded-lg px-3 py-2 transition-colors hover:bg-app-raised">
            <AppIcon name="school" class="text-app-muted" />
            <span class="min-w-0 flex-1"><span class="block break-words font-medium">{{ item.name }}</span><span class="block text-sm tabular-nums text-app-muted">{{ item.isInactive ? `Inactive, ${item.detail.toLowerCase()}` : item.detail }}</span></span>
            <AppIcon name="right" class="!size-4 text-app-muted" />
          </NuxtLink>
        </li>
      </ul>
      <p v-else-if="!school" class="app-card mt-6 text-app-muted">A room belongs to a school, and there is no school yet. <NuxtLink v-if="user?.role === 'super_admin'" to="/admin/schools/new" class="font-medium text-app-link underline underline-offset-4">Add a school first</NuxtLink></p>
      <template v-else-if="all.length">
        <div class="mt-4 flex flex-wrap items-end gap-x-4 gap-y-3">
          <AppSearch v-model="search" label="Find a room" placeholder="Search by name or floor" class="w-full sm:w-96" />
        </div>
        <AppPillTabs v-model="shown" :tabs="tabs" label="Status" panel="rooms" class="mt-6" />
        <div id="rooms" role="tabpanel" :aria-labelledby="`tab-${shown}`" class="mt-5">
          <div v-if="rooms.length" class="rounded-xl bg-app-card p-2 sm:p-5">
            <table class="w-full table-fixed text-left text-[0.9375rem]">
              <caption class="sr-only">Rooms of {{ school.name }}</caption>
              <thead class="text-xs max-sm:sr-only">
                <tr class="[&>th]:bg-app-bg [&>th]:py-3 [&>th]:font-semibold">
                  <th scope="col" class="rounded-l-lg px-3 sm:px-5">Room</th>
                  <th scope="col" class="hidden w-32 px-2 sm:table-cell lg:w-44">Floor</th>
                  <th scope="col" class="hidden w-24 px-2 sm:table-cell lg:w-36">Chairs</th>
                  <th scope="col" class="hidden w-36 px-2 sm:table-cell lg:w-48" :class="isAdmin ? '' : 'rounded-r-lg'">Used</th>
                  <th v-if="isAdmin" scope="col" class="w-28 rounded-r-lg"><span class="sr-only">Actions</span></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-app-line">
                <tr v-for="room in rooms" :key="room.uuid">
                  <th scope="row" class="px-3 py-2 font-medium sm:px-5">
                    <NuxtLink :to="roomPath(room.uuid)" class="inline-flex min-h-11 max-w-full items-center underline-offset-4 hover:underline"><span class="min-w-0 break-words">{{ room.name }}</span></NuxtLink>
                    <span class="block break-words pb-1.5 text-sm font-normal text-app-muted sm:hidden">{{ [floorText(room.floor), counted(room.chairs.length, 'chair', 'chairs'), usage(room)].filter(Boolean).join(', ') }}</span>
                  </th>
                  <td class="hidden px-2 sm:table-cell" :class="room.floor === null ? 'text-app-muted' : ''">{{ floorText(room.floor) || 'Not set' }}</td>
                  <td class="hidden px-2 tabular-nums sm:table-cell">{{ room.chairs.length }}</td>
                  <td class="hidden px-2 tabular-nums sm:table-cell" :class="room.times.length ? '' : 'text-app-muted'">{{ usage(room) }}</td>
                  <td v-if="isAdmin" class="w-28 py-2 pr-1 align-top sm:pr-2">
                    <div class="flex justify-end gap-1">
                      <NuxtLink :to="roomPath(room.uuid, 'edit')" class="app-icon-button" title="Edit" :aria-label="`Edit ${room.name}`"><AppIcon name="edit" class="!size-4" /></NuxtLink>
                      <button type="button" class="app-icon-button" :title="room.is_active ? 'Make inactive' : 'Make active'" :aria-label="`Make ${room.name} ${room.is_active ? 'inactive' : 'active'}`" @click="toggle(room)"><AppIcon :name="room.is_active ? 'archive' : 'undo'" class="!size-4" /></button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="app-card text-app-muted">{{ search.trim() ? `No ${shown} rooms match. Try other words.` : `No ${shown} rooms.` }}</p>
        </div>
      </template>
      <p v-else class="app-card mt-6 text-app-muted">{{ isAdmin ? school.status === 'inactive' ? 'No rooms. This school is inactive.' : 'No rooms in this school yet. Use Add room to make the first one, then classes can choose it in their schedule.' : 'No rooms in this school yet. An admin adds them.' }}</p>
    </AppLoad>

    <RoomStop v-if="stopping" :name="stopping.name" :action="stop" @close="stopping = undefined" />
  </div>
</template>
