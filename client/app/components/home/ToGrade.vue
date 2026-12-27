<script setup lang="ts">
/** On Home only the first ones, on Assignments everything. */
const props = defineProps<{ all?: boolean }>();
const HOME_COUNT = 5;

const today = useToday();
const { data, error, refresh } = useToGrade();
const shown = computed(() => (props.all ? data.value : data.value?.slice(0, HOME_COUNT)));
const total = computed(() => data.value?.reduce((sum, item) => sum + (item.waiting_count ?? 0), 0));
</script>

<template>
  <HomeWorkList title="To grade" :count="total" :more="!all && (data?.length ?? 0) > HOME_COUNT">
    <AppLoad :data="data" :error="error" what="the work to grade" class="px-5 pb-3 sm:px-6" @retry="refresh()">
      <p v-if="!shown?.length" class="px-5 pb-5 text-app-muted sm:px-6">Nothing to grade. What your students submit shows up here.</p>
      <ul v-else class="divide-y divide-app-line border-t border-app-line">
        <li v-for="item in shown" :key="dueKey(item)">
          <HomeWorkLink :to="coursePath(item.course?.uuid, item.uuid, item.class?.uuid)" :title="item.title" :detail="className(item.course, item.class?.code ?? '')">
            <span class="block font-medium">{{ counted(item.waiting_count ?? 0, 'student', 'students') }}</span>
            <span v-if="item.waiting_since" class="block text-app-muted">since {{ sinceDay(schoolDate(item.waiting_since), today) }}</span>
          </HomeWorkLink>
        </li>
      </ul>
    </AppLoad>
  </HomeWorkList>
</template>
