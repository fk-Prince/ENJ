<script setup lang="ts">
import type { EnrollmentClass, SubjectProblem } from '~/api/types';

/** Classes with their schedule and the units together. On a phone it is a list. */
const props = defineProps<{ classes: EnrollmentClass[]; maxUnits: number; problems?: SubjectProblem[]; caption: string }>();
const units = computed(() => unitsOf(props.classes));
const isOver = computed(() => units.value > props.maxUnits);
const wrong = (item: EnrollmentClass) => problemsOfClass(props.problems ?? [], item.uuid);
</script>

<template>
  <div class="text-sm">
    <table class="hidden w-full table-fixed text-left md:table">
      <caption class="sr-only">{{ caption }}</caption>
      <thead class="text-xs">
        <tr class="[&>th]:bg-app-bg [&>th]:px-3 [&>th]:py-3 [&>th]:font-semibold">
          <th scope="col" class="w-[34%] rounded-l-lg">Subject</th>
          <th scope="col" class="w-24">Class</th>
          <th scope="col">Teacher</th>
          <th scope="col" class="w-[28%]">Schedule</th>
          <th scope="col" class="w-20 rounded-r-lg text-right">Units</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-app-line">
        <tr v-for="item in classes" :key="item.uuid" class="align-top [&>td]:break-words [&>td]:px-3 [&>td]:py-3">
          <th scope="row" class="break-words px-3 py-3 font-normal">
            <span class="font-medium">{{ item.course.title }}</span><span class="block text-app-muted">{{ item.course.code }}</span>
            <span v-for="problem in wrong(item)" :key="problem.text" class="mt-1 block text-xs text-app-danger">{{ problem.text }}</span>
          </th>
          <td>{{ item.code }}</td>
          <td :class="item.teacher ? '' : 'text-app-muted'">{{ item.teacher ?? 'No teacher yet' }}</td>
          <td><EnrollmentTimes :schedules="item.schedules" :none="TIME_FOLLOWS" /></td>
          <td class="text-right tabular-nums">{{ item.course.units }}</td>
        </tr>
      </tbody>
      <tfoot>
        <tr class="border-t border-app-line font-semibold [&>*]:px-3 [&>*]:py-3">
          <th scope="row">Total</th>
          <td colspan="4" class="text-right tabular-nums" :class="isOver ? 'text-app-danger' : ''">{{ units }} of {{ maxUnits }} units</td>
        </tr>
      </tfoot>
    </table>

    <div class="md:hidden">
      <ul :aria-label="caption" class="divide-y divide-app-line border-y border-app-line">
        <li v-for="item in classes" :key="item.uuid" class="break-words py-3">
          <span class="flex items-baseline justify-between gap-4"><span class="min-w-0 font-medium">{{ item.course.title }}</span><span class="shrink-0 tabular-nums">{{ counted(item.course.units, 'unit', 'units') }}</span></span>
          <span class="block text-app-muted">{{ item.course.code }}, class {{ item.code }}</span>
          <span class="block text-app-muted">{{ item.teacher ?? 'No teacher yet' }}</span>
          <EnrollmentTimes :schedules="item.schedules" :none="TIME_FOLLOWS" class="mt-1" />
          <span v-for="problem in wrong(item)" :key="problem.text" class="mt-1 block text-xs text-app-danger">{{ problem.text }}</span>
        </li>
      </ul>
      <p class="flex justify-between gap-4 py-3 font-semibold"><span>Total</span><span class="tabular-nums" :class="isOver ? 'text-app-danger' : ''">{{ units }} of {{ maxUnits }} units</span></p>
    </div>
  </div>
</template>
