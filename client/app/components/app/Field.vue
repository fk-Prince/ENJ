<script setup lang="ts">
/** Label and error for fields that are not an AppInput or AppCombobox, like files. */
const props = defineProps<{ label: string; error?: string; hint?: string; required?: boolean }>();
const id = useId();
const root = ref<HTMLElement>();
// The file field is in the slot, so it gets its error state here.
watch(() => props.error, (error) => {
  const field = root.value?.querySelector('input');
  field?.setAttribute('aria-invalid', String(!!error));
  field?.setAttribute('aria-describedby', `${id}-note`);
}, { flush: 'post' });
</script>

<template>
  <div ref="root">
    <label class="block">
      <span class="app-label">{{ label }}<span v-if="required" class="ml-0.5 text-app-danger" aria-hidden="true">*</span></span>
      <slot />
    </label>
    <p v-if="error" :id="`${id}-note`" class="mt-1.5 text-xs text-app-danger">{{ error }}</p>
    <p v-else-if="hint" class="mt-1.5 text-xs text-app-muted">{{ hint }}</p>
  </div>
</template>
