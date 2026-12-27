<script setup lang="ts">
/** Shows the slot once there is data. Until then: a loading line, or what went wrong. A class is for those lines. */
defineOptions({ inheritAttrs: false });
const props = defineProps<{ data: unknown; error: unknown; what: string }>();
defineEmits<{ retry: [] }>();

// Trying again doesn't help when it was removed, or when this person may not see it.
const isGone = computed(() => [403, 404].includes((props.error as { statusCode?: number } | null)?.statusCode ?? 0));
</script>

<template>
  <slot v-if="data" />
  <p v-else-if="isGone" role="alert" class="py-4 text-app-muted" :class="$attrs.class">We can't show {{ what }}. It was removed, or you don't have access to it.</p>
  <div v-else-if="error" role="alert" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 text-sm text-app-muted" :class="$attrs.class">
    Couldn't load {{ what }}.
    <button type="button" class="min-h-11 font-medium text-app-link underline underline-offset-4" @click="$emit('retry')">Try again</button>
  </div>
  <p v-else role="status" class="flex items-center gap-3 py-4 text-sm text-app-muted" :class="$attrs.class"><span class="size-4 animate-spin rounded-full border-2 border-app-line border-t-app-link motion-reduce:animate-none" aria-hidden="true" />Loading {{ what }}…</p>
</template>
