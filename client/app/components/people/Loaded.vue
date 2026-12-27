<script setup lang="ts">
import type { Friendship, Person } from '~/api/types';

/** A list of people straight from the API. Friends come wrapped in their friendship. */
const props = defineProps<{ url: string; empty: string }>();
const { data, error, refresh } = useApi<(Person | Friendship)[]>(props.url);
const people = computed(() => (data.value ?? []).map((item) => ('person' in item ? item.person : item)));
</script>

<template>
  <AppLoad :data="data" :error="error" what="this list" @retry="refresh()">
    <PeopleList v-if="people.length" :people="people" />
    <p v-else class="text-app-muted">{{ empty }}</p>
  </AppLoad>
</template>
