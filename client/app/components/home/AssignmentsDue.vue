<script setup lang="ts">
/** In the to-do list of students: how much they still have to hand in. The Assignments page has the whole list. */
const { data, error, refresh } = useToHandIn();
const overdue = computed(() => data.value?.filter((item) => item.isOverdue).length ?? 0);
</script>

<template>
  <AppLoad :data="data" :error="error" what="your assignments" @retry="refresh()">
    <NuxtLink v-if="data?.length" to="/assignments" class="-mx-2 flex min-h-11 items-center gap-3 rounded-lg px-2 text-sm font-medium text-app-link transition-colors hover:bg-app-raised">
      <AppIcon name="clipboard" class="!size-[1.125rem]" />
      <span>{{ counted(data.length, 'assignment', 'assignments') }} due</span>
      <span v-if="overdue" class="ml-auto font-semibold text-app-danger">{{ overdue }} overdue</span>
    </NuxtLink>
    <p v-else class="flex min-h-11 items-center gap-3 text-sm text-app-muted"><AppIcon name="check" class="!size-[1.125rem] text-app-link" />No assignments due</p>
  </AppLoad>
</template>
