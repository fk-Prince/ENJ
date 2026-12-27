<script setup lang="ts">
/** Search box, the same on every page. Other attributes go to the field itself. */
defineOptions({ inheritAttrs: false });
const model = defineModel<string>({ required: true });
defineProps<{ label: string; placeholder: string }>();
</script>

<template>
  <div class="relative" :class="$attrs.class">
    <AppIcon name="search" class="pointer-events-none absolute left-3.5 top-1/2 !size-4 -translate-y-1/2 text-app-muted" />
    <input v-bind="{ ...$attrs, class: undefined }" v-model="model" type="search" :aria-label="label" :placeholder="placeholder" class="app-input !mt-0 !pl-10" />
  </div>
</template>
