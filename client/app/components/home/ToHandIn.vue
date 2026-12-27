<script setup lang="ts">
/** On Assignments. Home only shows how many there are, see AssignmentsDue. */
const today = useToday();
const { data, error, refresh } = useToHandIn();
</script>

<template>
  <HomeWorkList title="Due" :count="data?.length">
    <AppLoad :data="data" :error="error" what="your assignments" class="px-5 pb-3 sm:px-6" @retry="refresh()">
      <p v-if="!data?.length" class="px-5 pb-5 text-app-muted sm:px-6">No assignments due. New ones show up here.</p>
      <ul v-else class="divide-y divide-app-line border-t border-app-line">
        <li v-for="item in data" :key="dueKey(item)">
          <HomeWorkLink :to="coursePath(item.course?.uuid, item.uuid)" :title="item.title" :detail="item.course?.title ?? ''">
            <span v-if="item.isOverdue" class="block font-semibold text-app-danger">Overdue</span>
            <span v-else class="block" :class="schoolDate(item.due_at) === today ? 'font-semibold' : 'font-medium'">{{ relativeDay(schoolDate(item.due_at), today) }}</span>
            <span class="block text-app-muted">{{ item.isOverdue ? relativeDay(schoolDate(item.due_at), today) : schoolTime(item.due_at) }}</span>
          </HomeWorkLink>
        </li>
      </ul>
    </AppLoad>
  </HomeWorkList>
</template>
