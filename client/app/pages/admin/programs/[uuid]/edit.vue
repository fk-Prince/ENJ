<script setup lang="ts">
import type { Program } from '~/api/types';

definePageMeta({ layout: 'admin' });

const { data: program, error, refresh } = useApi<Program>(`/api/programs/${useRoute().params.uuid}`, false);
const { isFresh, reload } = useFresh(refresh, error);
useSeoMeta({ title: () => `${program.value ? `Edit ${program.value.name}` : 'Edit program'} | ENJ Universal Skills Development Institute` });
</script>

<template>
  <ProgramForm v-if="program && isFresh" :program="program" />
  <AppLoad v-else :data="undefined" :error="error" what="this program" class="mt-4" @retry="reload()" />
</template>
