<script setup lang="ts">
const props = defineProps<{ date: string; items: CalendarItem[] }>();

const today = useToday();
const days = computed(() => weekDays(props.date));
const HOURS = Array.from({ length: 24 }, (_, hour) => hour);
const hourName = (hour: number) => `${hour % 12 || 12} ${hour < 12 ? 'AM' : 'PM'}`;
const at = (date: string, hour: number) => props.items.filter((item) => item.date === date && item.hour === hour);

// Opens at the first activity of the week, or at the start of a school day.
const scroller = ref<HTMLElement>();
const START_OF_DAY = 7;
const showFirst = () => {
  const hours = props.items.filter((item) => days.value.includes(item.date)).map((item) => item.hour);
  const row = scroller.value?.querySelector<HTMLElement>(`[data-hour="${hours.length ? Math.min(...hours) : START_OF_DAY}"]`);
  if (scroller.value && row) scroller.value.scrollTop = row.offsetTop - 120;
};
onMounted(showFirst);
watch(() => [props.date, props.items], showFirst, { flush: 'post' });
</script>

<template>
  <div ref="scroller" class="relative max-h-[42rem] overflow-auto rounded-xl bg-app-card" tabindex="0" role="region" aria-label="Week by hour">
    <table class="w-full min-w-[46rem] table-fixed border-separate border-spacing-0 text-left">
      <thead class="sticky top-0 z-10 bg-app-card text-center text-xs">
        <tr>
          <th scope="col" class="w-16 border-b border-app-line"><span class="sr-only">Hour</span></th>
          <th v-for="day in days" :key="day" scope="col" class="border-b border-app-line py-2 font-medium" :aria-current="day === today ? 'date' : undefined">
            <span class="block text-app-muted">{{ formatDate(day, { weekday: 'short' }) }}</span>
            <span class="mx-auto mt-1 grid size-8 place-items-center rounded-full text-sm font-semibold" :class="day === today ? 'bg-primary-600 text-white' : ''">{{ Number(day.slice(8)) }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="hour in HOURS" :key="hour" :data-hour="hour">
          <th scope="row" class="h-11 border-b border-app-line pr-3 pt-1 text-right align-top text-xs font-normal text-app-muted">{{ hourName(hour) }}</th>
          <td v-for="day in days" :key="day" class="border-b border-l border-app-line p-1 align-top">
            <div class="grid grid-cols-[minmax(0,1fr)] gap-1"><CalendarEvent v-for="item in at(day, hour)" :key="item.key" :item="item" /></div>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
