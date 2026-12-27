<script setup lang="ts">
const props = defineProps<{ date: string; items: CalendarItem[] }>();
const today = useToday();
const days = computed(() => weekDays(props.date).map((date) => ({ date, items: props.items.filter((item) => item.date === date) })));
</script>

<template>
  <ol class="divide-y divide-app-line rounded-xl bg-app-card">
    <li v-for="day in days" :key="day.date" class="grid gap-x-6 gap-y-1 px-4 py-4 sm:grid-cols-[9rem_minmax(0,1fr)] sm:px-6">
      <h2 class="flex min-h-11 items-center gap-2 text-sm font-semibold" :aria-current="day.date === today ? 'date' : undefined">
        {{ formatDate(day.date, { weekday: 'short', month: 'short', day: 'numeric' }) }}
        <span v-if="day.date === today" class="rounded-full bg-primary-600 px-2.5 py-0.5 text-xs text-white">Today</span>
      </h2>
      <ul v-if="day.items.length" class="-mx-3"><li v-for="item in day.items" :key="item.key"><CalendarEvent :item="item" wide /></li></ul>
      <p v-else class="flex min-h-8 items-center text-sm text-app-muted sm:min-h-11">Nothing is due.</p>
    </li>
  </ol>
</template>
