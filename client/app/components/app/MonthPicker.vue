<script setup lang="ts">
/** A small month to choose a day from. Days with something due have a dot. */
const month = defineModel<string>('month', { required: true });
const props = defineProps<{ selected: string; due: string[]; /** For in a form. */ small?: boolean }>();
defineEmits<{ select: [date: string] }>();

const today = useToday();
const titleId = useId();
const days = computed(() => monthDays(month.value, 6).map((date) => ({
  date,
  number: Number(date.slice(8)),
  inMonth: date.slice(0, 7) === month.value.slice(0, 7),
  due: props.due.filter((item) => item === date).length,
})));
const dayLabel = (day: { date: string; due: number }) =>
  `${formatDate(day.date, { weekday: 'long', month: 'long', day: 'numeric' })}${day.due ? `, ${day.due} due` : ''}`;
</script>

<template>
  <div>
    <div class="flex items-center justify-between">
      <h2 :id="titleId" class="font-semibold" :class="small ? 'text-[0.8125rem]' : ''" aria-live="polite">{{ formatDate(month, { month: 'long', year: 'numeric' }) }}</h2>
      <div class="-mr-2.5 flex">
        <button type="button" class="app-icon-button" aria-label="Previous month" @click="month = moveMonth(month, -1)"><AppIcon name="left" class="!size-4" /></button>
        <button type="button" class="app-icon-button" aria-label="Next month" @click="month = moveMonth(month, 1)"><AppIcon name="right" class="!size-4" /></button>
      </div>
    </div>
    <div class="grid grid-cols-7 text-center font-medium text-app-muted" :class="small ? 'text-[0.6875rem]' : 'mt-1 text-xs'" aria-hidden="true">
      <span v-for="(day, index) in ['S', 'M', 'T', 'W', 'T', 'F', 'S']" :key="index" :class="small ? 'py-1' : 'py-2'">{{ day }}</span>
    </div>
    <div role="group" :aria-labelledby="titleId" class="grid grid-cols-7 justify-items-center gap-0.5 tabular-nums" :class="small ? 'text-xs' : 'text-sm'">
      <button
        v-for="day in days"
        :key="day.date"
        type="button"
        class="relative grid aspect-square w-full place-items-center rounded-full transition-colors hover:bg-app-raised aria-pressed:ring-2 aria-pressed:ring-accent-500"
        :class="[small ? 'max-w-8' : 'max-w-11', day.inMonth ? '' : 'text-app-muted', day.date === today ? '!bg-primary-600 font-semibold !text-white' : '']"
        :aria-pressed="day.date === selected"
        :aria-current="day.date === today ? 'date' : undefined"
        :aria-label="dayLabel(day)"
        @click="$emit('select', day.date)"
      >
        {{ day.number }}
        <span v-if="day.due" class="absolute bottom-1 size-1.5 rounded-full bg-accent-500" />
      </button>
    </div>
  </div>
</template>
