<script setup lang="ts">
import type { ClassTime } from '~/utils/portal';

/** Classes with their time, room and teacher. A table, and on a phone a list. */
defineProps<{ times: ClassTime[]; /** With the day of each. */ showDay?: boolean; empty: string }>();
</script>

<template>
  <div class="p-3">
    <p v-if="!times.length" class="px-2 py-2 text-sm text-app-muted">{{ empty }}</p>
    <template v-else>
      <table class="hidden w-full text-left text-sm sm:table">
        <thead class="bg-app-raised text-app-muted">
          <tr>
            <th scope="col" class="rounded-l px-4 py-2.5 font-medium">Subject</th>
            <th v-if="showDay" scope="col" class="px-4 py-2.5 font-medium">Day</th>
            <th scope="col" class="px-4 py-2.5 font-medium">Time</th>
            <th scope="col" class="px-4 py-2.5 font-medium">Room</th>
            <th scope="col" class="rounded-r px-4 py-2.5 font-medium">Teacher</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-app-line">
          <tr v-for="time in times" :key="time.key">
            <td class="min-w-0 break-words px-4 py-3 font-medium">{{ time.title }}<span class="block font-normal text-app-muted">{{ time.code }}</span></td>
            <td v-if="showDay" class="px-4 py-3">{{ time.day }}</td>
            <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ time.hours }}</td>
            <td class="px-4 py-3">{{ time.room }}</td>
            <td class="px-4 py-3">
              <span class="flex items-center gap-3"><AppAvatar v-if="time.photo" :person="time.photo" class="size-9 bg-app-raised text-xs" />{{ time.teacher }}</span>
            </td>
          </tr>
        </tbody>
      </table>
      <ul class="divide-y divide-app-line text-sm sm:hidden">
        <li v-for="time in times" :key="time.key" class="break-words px-2 py-3">
          <p class="font-medium tabular-nums text-app-link">{{ [showDay && time.day, time.hours].filter(Boolean).join(', ') }}</p>
          <p class="mt-0.5 font-medium">{{ time.title }}</p>
          <p class="text-app-muted">{{ [time.code, time.room, time.teacher].join(', ') }}</p>
        </li>
      </ul>
    </template>
  </div>
</template>
