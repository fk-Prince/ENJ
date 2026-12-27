<script setup lang="ts">
import type { CourseClass, User } from '~/api/types';

/** The students of one class. They see the course only while they are in a class of it. Only the office changes that, while the term is open. */
const props = defineProps<{ item: CourseClass }>();
const emit = defineEmits<{ changed: [] }>();

const user = useUser();
const canEnroll = computed(() => isOfficeRole(user.value?.role) && props.item.term.is_open);
const { data, error, refresh } = useApi<User[]>(`/api/classes/${props.item.uuid}/students`);

const removing = ref<User>();
const remove = async () => {
  await apiRequest(`/api/classes/${props.item.uuid}/students/${removing.value!.uuid}`, 'DELETE');
  await refresh();
  emit('changed');
};
</script>

<template>
  <section aria-labelledby="students-title">
    <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <h2 id="students-title" class="text-lg font-semibold">Students <span v-if="data?.length" class="text-sm font-normal tabular-nums text-app-muted">{{ data.length }}</span></h2>
      <NuxtLink v-if="canEnroll" :to="enrollPath(item.uuid)" class="app-button gap-2"><AppIcon name="plus" class="!size-4" />Put students in this class</NuxtLink>
    </div>
    <p v-if="!item.term.is_open" class="mt-1 text-sm text-app-muted">{{ item.term.name }} is closed, so nobody can be enrolled or removed anymore.</p>
    <AppLoad :data="data" :error="error" what="students" @retry="refresh()">
      <PeopleList v-if="data?.length" :people="data" class="mt-3">
        <template v-if="canEnroll" #actions="{ person }">
          <button type="button" class="app-button" :aria-label="`Take ${person.name} out of this class`" @click="removing = person">Remove</button>
        </template>
      </PeopleList>
      <p v-else class="mt-3 text-app-muted">{{ item.term.is_open ? `Nobody is in class ${item.code} yet.` : `Nobody was in class ${item.code}.` }}</p>
    </AppLoad>

    <EnrollmentRemove v-if="removing" :name="removing.name" :action="remove" @close="removing = undefined" />
  </section>
</template>
