<script setup lang="ts">
import type { Room } from '~/api/types';

definePageMeta({ layout: 'admin' });

const { data: room, error, refresh } = useApi<Room>(`/api/rooms/${useRoute().params.uuid}`, false);
const { isFresh, reload } = useFresh(refresh, error);
useSeoMeta({ title: () => `${room.value ? `Edit ${room.value.name}` : 'Edit room'} | ENJ Universal Skills Development Institute` });
</script>

<template>
  <RoomForm v-if="room && isFresh" :room="room" />
  <AppLoad v-else :data="undefined" :error="error" what="this room" class="mt-4" @retry="reload()" />
</template>
