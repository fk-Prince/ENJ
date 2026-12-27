<script setup lang="ts">
const props = defineProps<{ date: string; items: CalendarItem[] }>();
defineEmits<{ open: [date: string] }>();

const today = useToday();
const MAX_SHOWN = 3;
const days = computed(() => monthDays(props.date).map((date) => {
  const items = props.items.filter((item) => item.date === date);
  // One "2 more" line takes the place of an activity, so it only shows from two on.
  const shown = items.length > MAX_SHOWN ? items.slice(0, MAX_SHOWN - 1) : items;
  return { date, items, shown, inMonth: date.slice(0, 7) === props.date.slice(0, 7) };
}));
</script>

<template>
  <div class="overflow-hidden rounded-xl bg-app-card">
    <div class="grid grid-cols-7 border-b border-app-line text-center text-xs font-medium text-app-muted" aria-hidden="true">
      <span v-for="day in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="day" class="py-3">{{ day }}</span>
    </div>
    <ol class="grid grid-cols-7 gap-px bg-app-line">
      <li v-for="day in days" :key="day.date" class="min-w-0 bg-app-card p-1 sm:min-h-32 sm:p-1.5" :class="day.inMonth ? '' : 'text-app-muted'">
        <button type="button" class="mx-auto grid size-11 place-items-center rounded-full text-sm tabular-nums hover:bg-app-raised sm:size-8" :class="day.date === today ? '!bg-primary-600 font-semibold text-white' : ''" :aria-current="day.date === today ? 'date' : undefined" :aria-label="`${formatDate(day.date, { weekday: 'long', month: 'long', day: 'numeric' })}, ${day.items.length} due. Open this week`" @click="$emit('open', day.date)">{{ Number(day.date.slice(8)) }}</button>
        <!-- A phone has only room for dots. The day itself opens the list. -->
        <div v-if="day.items.length" class="mt-1 flex justify-center gap-1 pb-1 sm:hidden" aria-hidden="true"><span v-for="item in day.shown" :key="item.key" class="size-1.5 rounded-full" :class="item.color" /></div>
        <ul class="mt-1 hidden gap-1 sm:grid">
          <li v-for="item in day.shown" :key="item.key" class="min-w-0"><CalendarEvent :item="item" /></li>
          <li v-if="day.shown.length < day.items.length"><button type="button" class="min-h-8 w-full rounded-lg px-2 text-left text-xs font-medium text-app-link hover:bg-app-raised" @click="$emit('open', day.date)">{{ day.items.length - day.shown.length }} more</button></li>
        </ul>
      </li>
    </ol>
  </div>
</template>
