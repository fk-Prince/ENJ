<script setup lang="ts">
/** One activity in the calendar. Opens it in its course. */
const props = defineProps<{ item: CalendarItem; wide?: boolean }>();
const user = useUser();
/** Students are in one class, so they don't need its code. */
const inClass = computed(() => (user.value?.role === 'student' ? undefined : props.item.class));
const where = computed(() => (inClass.value ? className(props.item.course, inClass.value.code) : props.item.course.title));
</script>

<template>
  <NuxtLink
    :to="coursePath(item.course.uuid, item.uuid, inClass?.uuid)"
    class="flex items-start gap-2 rounded-lg text-left text-xs transition-colors"
    :class="wide ? 'min-h-14 px-3 py-2.5 !text-sm hover:bg-app-raised' : 'bg-app-raised px-2 py-1.5 hover:bg-app-line'"
    :title="`${item.title}, ${where}`"
  >
    <span class="mt-1 size-2.5 shrink-0 rounded-full" :class="item.color" aria-hidden="true" />
    <span class="min-w-0 flex-1">
      <span class="block font-medium" :class="[wide ? 'break-words' : 'line-clamp-2 break-words', item.isDone ? 'text-app-muted line-through' : '']">{{ item.title }}</span>
      <span class="block text-app-muted" :class="wide ? '' : 'truncate'">{{ item.time }}<template v-if="wide">, {{ where }}</template><template v-if="item.isDone">, submitted</template></span>
    </span>
  </NuxtLink>
</template>
