<script setup lang="ts">
/** Picks the due day from a month. The time stays as it is, that is for the normal date and time field. */
const due = defineModel<string>({ required: true });

const today = useToday();
const titleId = useId();
const day = computed(() => due.value.slice(0, 10));
const month = ref(day.value || today.value);
// Typing another date in the normal field shows that month here. Half a date is empty.
watch(day, (date) => {
  if (date) month.value = date;
});
const choose = (date: string) => {
  due.value = `${date}T${due.value.slice(11, 16) || '23:59'}`;
};
</script>

<template>
  <div role="group" :aria-labelledby="titleId">
    <p :id="titleId" class="app-label">Due date</p>
    <div class="mt-1.5 rounded-lg border-[1.5px] border-app-line bg-app-bg px-3 pb-2">
      <AppMonthPicker v-model:month="month" small :selected="day" :due="[]" @select="choose" />
    </div>
  </div>
</template>
